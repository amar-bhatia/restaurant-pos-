<?php

namespace App\Core\Http\Middleware;

use App\Core\Models\Outlet;
use App\Core\Models\Tenant;
use App\Core\Support\CurrentContext;
use App\Core\Tenancy\TenantScope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acts for the signed-in user's restaurant and the outlet they work at: their own outlet, or for
 * staff who cover every outlet, the one chosen in the session. Also shares both with every view.
 */
class ResolveContext
{
    public function __construct(protected CurrentContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Deactivated while signed in: out at the next click.
        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'This account has been deactivated.'], 401)
                : redirect()->route('login')->withErrors(['login' => 'This account has been deactivated.']);
        }

        if ($user) {
            $outletId = $user->outlet_id ?? $request->session()->get('outlet_id');

            // Session lost its outlet (or it was deleted): fall back to the first one.
            if (! $outletId && $user->tenant_id) {
                $outletId = Outlet::withoutGlobalScope(TenantScope::class)->where('tenant_id', $user->tenant_id)->orderBy('name')->value('id');
                $request->session()->put('outlet_id', $outletId);
            }

            $this->context->set($user->tenant_id, $outletId);

            View::share([
                'currentTenant' => $user->tenant_id ? Tenant::find($user->tenant_id) : null,
                'currentOutlet' => $outletId ? Outlet::find($outletId) : null,
                'switchableOutlets' => $user->outlet_id === null ? Outlet::orderBy('name')->get(['id', 'name']) : collect(),
            ]);
        }

        return $next($request);
    }
}
