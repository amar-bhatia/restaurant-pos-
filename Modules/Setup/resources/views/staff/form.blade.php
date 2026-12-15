<x-layouts.app help="staff" :title="$staff->exists ? 'Edit '.$staff->name : 'Add staff'">
    <x-page-header :title="$staff->exists ? 'Edit staff' : 'Add staff'" :subtitle="$staff->exists ? $staff->name : null" />

    <form method="POST" action="{{ $staff->exists ? route('setup.staff.update', $staff) : route('setup.staff.store') }}" class="card" style="max-width: 720px">
        @csrf @if ($staff->exists) @method('PUT') @endif
        <div class="card-body row">
            <x-form.input class="col-md-6" name="name" label="Full name" :value="$staff->name" required autofocus />
            <x-form.input class="col-md-6" name="phone" label="Phone" :value="$staff->phone" inputmode="tel" />

            <x-form.input class="col-md-6" name="username" label="Username" :value="$staff->username" help="What they type to sign in" required autocapitalize="none" autocomplete="off" />
            <x-form.input class="col-md-6" name="password" type="password" :label="$staff->exists ? 'New password' : 'Password'"
                :help="$staff->exists ? 'Leave empty to keep the current password' : 'At least 6 characters'" autocomplete="new-password" :required="! $staff->exists" />

            <x-form.select class="col-md-6" name="role_id" label="Role" :options="$roles" :value="$staff->role_id" placeholder="Select role" required
                help="What they can do. Roles are managed under People → Roles." />
            <x-form.select class="col-md-6" name="outlet_id" label="Works at" :options="$outlets" :value="$staff->outlet_id" placeholder="All outlets"
                help="One outlet, or all of them for owners and managers" />

            <x-form.input class="col-md-6" name="email" type="email" label="Email (optional)" :value="$staff->email" help="They can also sign in with it" />
            <div class="col-md-6 pt-md-4">
                <x-form.check name="is_active" label="Can sign in" :checked="$staff->is_active ?? true" help="Turn off to stop access without deleting the person" />
            </div>
        </div>
        <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Save</button>
            <a href="{{ route('setup.staff.index') }}" class="btn btn-light">Cancel</a>
        </div>
    </form>
</x-layouts.app>
