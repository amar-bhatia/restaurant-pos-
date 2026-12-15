<?php

namespace Modules\Setup\Http\Controllers;

use App\Core\Models\Role;
use App\Core\Support\Audit;
use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Roles: named sets of permissions (config/permissions.php) that staff are given. */
class RoleController extends Controller
{
    public function index(): View
    {
        return view('setup::roles.index', [
            'roles' => Role::orderBy('name')->get(),
            'staffCounts' => User::query()->selectRaw('role_id, count(*) as total')->groupBy('role_id')->pluck('total', 'role_id'),
        ]);
    }

    public function create(): View
    {
        return view('setup::roles.form', ['role' => new Role(['permissions' => []]), 'groups' => config('permissions')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $role = Role::create($data + ['is_system' => false]);
        Audit::log('role.created', $role, null, ['permissions' => count($data['permissions'])]);

        return redirect()->route('setup.roles.index')->with('success', "Role \"{$role->name}\" added.");
    }

    public function edit(Role $role): View
    {
        abort_if($this->isOwnerRole($role), 403, 'The Owner role always has full access.');

        return view('setup::roles.form', ['role' => $role, 'groups' => config('permissions')]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_if($this->isOwnerRole($role), 403, 'The Owner role always has full access.');
        $data = $this->validated($request, $role);

        // Permissions this person cannot give are shown disabled, so they are not submitted. Keep them.
        $user = $request->user();
        $data['permissions'] = array_values(array_unique([...$data['permissions'], ...array_filter($role->permissions ?? [], fn ($p) => ! $user->hasPermission($p))]));

        $role->update($data);
        Audit::log('role.updated', $role, null, ['permissions' => count($data['permissions'])]);

        return redirect()->route('setup.roles.index')->with('success', "Role \"{$role->name}\" saved.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->is_system) {
            return back()->with('error', "\"{$role->name}\" is a built-in role and can't be deleted.");
        }
        if (User::where('role_id', $role->id)->exists()) {
            return back()->with('error', "Staff still have the role \"{$role->name}\". Move them to another role first.");
        }

        $role->delete();
        Audit::log('role.deleted', $role);

        return back()->with('success', "Role \"{$role->name}\" deleted.");
    }

    protected function validated(Request $request, ?Role $role = null): array
    {
        $known = collect(config('permissions'))->flatMap(fn ($group) => array_keys($group))->all();

        $data = $request->validate([
            // Includes deleted roles on purpose: their rows still hold the name in the database.
            'name' => ['required', 'string', 'max:60', (new UniqueName('roles'))->includingDeleted()->ignore($role?->id)],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in($known)],
        ]);

        $permissions = array_values(array_unique($data['permissions'] ?? []));

        // You can only hand out access you have yourself.
        if (! $request->user()->canGrant($permissions)) {
            throw ValidationException::withMessages(['permissions' => 'You can only give permissions that you have yourself.']);
        }

        return ['name' => $data['name'], 'permissions' => $permissions];
    }

    protected function isOwnerRole(Role $role): bool
    {
        return in_array('*', $role->permissions ?? [], true);
    }
}
