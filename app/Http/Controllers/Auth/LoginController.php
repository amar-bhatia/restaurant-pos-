<?php

namespace App\Http\Controllers\Auth;

use App\Core\Models\Outlet;
use App\Core\Tenancy\TenantScope;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login', ['notInstalled' => ! User::withoutGlobalScope(TenantScope::class)->exists()]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::withoutGlobalScope(TenantScope::class)
            ->where(fn ($q) => $q->where('email', $data['login'])->orWhere('username', $data['login']))
            ->get()
            ->first(fn (User $u) => Hash::check($data['password'], $u->password));

        if (! $user || ! $user->is_active) {
            throw ValidationException::withMessages(['login' => 'These details do not match an active account.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $request->session()->put('outlet_id', $user->outlet_id
            ?? Outlet::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)->orderBy('name')->value('id'));

        // Captains (take orders, no money handling) start on their phone screen.
        $home = $user->can('billing.settle') || ! $user->can('kot.create') ? route('dashboard') : route('captain');

        return redirect()->intended($home);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
