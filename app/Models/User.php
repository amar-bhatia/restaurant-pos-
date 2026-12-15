<?php

namespace App\Models;

use App\Core\Models\Outlet;
use App\Core\Models\Role;
use App\Core\Tenancy\BelongsToTenant;
use App\Core\Tenancy\TenantScope;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;

/**
 * Staff member of a restaurant, with one role and an optional home outlet.
 */
#[Hidden(['password', 'pin', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasApiTokens, HasFactory, HasUlids, Notifiable, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'pin' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withoutGlobalScope(TenantScope::class);   // a deleted role grants nothing
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class)->withoutGlobalScopes();
    }

    public function isPlatformAdmin(): bool
    {
        return $this->tenant_id === null;
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isPlatformAdmin() || (bool) $this->role?->allows($permission);
    }

    /** Whether this person may give away all of these permissions (nobody can hand out more than they have). */
    public function canGrant(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (! $this->hasPermission($permission)) {
                return false;
            }
        }

        return true;
    }

    public function checkPin(string $pin): bool
    {
        return $this->pin !== null && Hash::check($pin, $this->pin);
    }

    public function canAccessOutlet(string $outletId): bool
    {
        return $this->outlet_id === null || $this->outlet_id === $outletId;
    }
}
