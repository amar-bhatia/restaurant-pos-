<?php

namespace Modules\Setup\Http\Controllers;

use App\Core\Models\Outlet;
use App\Core\Models\Role;
use App\Core\Support\Audit;
use App\Core\Support\CurrentContext;
use App\Core\Validation\UniqueName;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Staff accounts: who can sign in, with which role, at which outlet. */
class StaffController extends Controller
{
    public function __construct(protected CurrentContext $context) {}

    public function index(): View
    {
        return view('setup::staff.index', [
            'staff' => User::with('role')->orderByDesc('is_active')->orderBy('name')->get(),
            'outlets' => Outlet::pluck('name', 'id'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(new User(['is_active' => true]), $request->user());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $user = User::create($data + ['tenant_id' => $this->context->tenantId]);
        Audit::log('staff.created', $user, null, ['role' => $user->role->name]);

        return redirect()->route('setup.staff.index')->with('success', "{$user->name} added. They can sign in with the username \"{$user->username}\".");
    }

    public function edit(Request $request, User $staff): View
    {
        $this->ensureManageable($request->user(), $staff);

        return $this->form($staff, $request->user());
    }

    public function update(Request $request, User $staff): RedirectResponse
    {
        $this->ensureManageable($request->user(), $staff);
        $data = $this->validated($request, $staff);

        // Never leave the restaurant without anyone who can manage everything.
        $losesOwner = $this->isLastOwner($staff)
            && (! $data['is_active'] || ! Role::find($data['role_id'])?->allows('*'));
        if ($losesOwner) {
            throw ValidationException::withMessages(['role_id' => 'This is the only owner. Make someone else an owner first.']);
        }
        if ($staff->is($request->user()) && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'You cannot deactivate your own account.']);
        }

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $staff->update($data);
        Audit::log('staff.updated', $staff, null, ['role' => $staff->role->name, 'active' => $staff->is_active, 'password_changed' => isset($data['password'])]);

        return redirect()->route('setup.staff.index')->with('success', "{$staff->name} saved.");
    }

    public function destroy(Request $request, User $staff): RedirectResponse
    {
        $this->ensureManageable($request->user(), $staff);

        if ($staff->is($request->user())) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        if ($this->isLastOwner($staff)) {
            return back()->with('error', 'This is the only owner. Make someone else an owner first.');
        }

        $staff->delete();
        Audit::log('staff.deleted', $staff);

        return back()->with('success', "{$staff->name} removed. Their past orders are kept.");
    }

    protected function form(User $staff, User $actor): View
    {
        return view('setup::staff.form', [
            'staff' => $staff,
            'roles' => Role::orderBy('name')->get()
                ->filter(fn (Role $role) => $actor->canGrant($role->permissions ?? []) || $role->id === $staff->role_id)
                ->mapWithKeys(fn (Role $role) => [$role->id => $role->name]),
            'outlets' => Outlet::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    protected function validated(Request $request, ?User $staff = null): array
    {
        $tenantId = $this->context->tenantId;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // Includes removed staff on purpose: their rows still hold the username in the database.
            'username' => ['required', 'string', 'alpha_dash', 'max:60', (new UniqueName('users', 'username'))->includingDeleted()->ignore($staff?->id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff?->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'role_id' => ['required', Rule::exists('roles', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'outlet_id' => ['nullable', Rule::exists('outlets', 'id')->where('tenant_id', $tenantId)->whereNull('deleted_at')],
            'password' => [$staff ? 'nullable' : 'required', 'string', 'min:6', 'max:100'],
            'is_active' => ['boolean'],
        ], [
            'username.alpha_dash' => 'Use letters, numbers, dashes and underscores only, with no spaces.',
            'email.unique' => 'This email is already used by another account.',
        ]);

        $role = Role::findOrFail($data['role_id']);
        if ($role->id !== $staff?->role_id && ! $request->user()->canGrant($role->permissions ?? [])) {
            throw ValidationException::withMessages(['role_id' => 'You cannot give a role with more access than your own.']);
        }

        $data['is_active'] = $request->boolean('is_active', true);
        // Optional fields left empty are not in the validated data.
        $data['outlet_id'] = $data['outlet_id'] ?? null;
        $data['email'] = $data['email'] ?? null;
        $data['phone'] = $data['phone'] ?? null;

        return $data;
    }

    /** People with more access than you are off limits to you. */
    protected function ensureManageable(User $actor, User $staff): void
    {
        abort_unless($actor->is($staff) || $actor->canGrant($staff->role?->permissions ?? []), 403, 'You cannot manage someone with more access than you.');
    }

    /** The only active user holding a role that grants everything. */
    protected function isLastOwner(User $staff): bool
    {
        if (! $staff->is_active || ! $staff->role?->allows('*')) {
            return false;
        }

        return User::where('is_active', true)->whereKeyNot($staff->id)
            ->whereIn('role_id', Role::all()->filter->allows('*')->pluck('id'))->doesntExist();
    }
}
