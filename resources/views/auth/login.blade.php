<x-layouts.guest title="Log in">
    <div class="card shadow-sm" style="width: 380px">
        <div class="card-body p-4">
            <div class="text-center mb-4">
                <i class="bi bi-receipt-cutoff fs-1 text-primary"></i>
                <h1 class="h5 mt-2 mb-0">{{ config('app.name') }}</h1>
                <div class="text-secondary small">Sign in to continue</div>
            </div>
            @if ($notInstalled)
                <div class="alert alert-warning small">
                    No restaurant is set up yet. Run <code>php artisan pos:install</code> to create one and its owner login.
                </div>
            @endif
            <form method="POST" action="{{ route('login') }}">
                @csrf
                <x-form.input name="login" label="Email or username" autofocus autocomplete="username" required />
                <x-form.input name="password" type="password" label="Password" autocomplete="current-password" required />
                <x-form.check name="remember" label="Keep me signed in on this device" />
                <button class="btn btn-primary w-100">Log in</button>
            </form>
        </div>
    </div>
</x-layouts.guest>
