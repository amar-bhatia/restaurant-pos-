<?php

namespace App\Core\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Staff role with a flat list of permission keys (see config/permissions.php). "*" grants everything.
 */
class Role extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_system' => 'boolean'];
    }

    public function allows(string $permission): bool
    {
        $granted = $this->permissions ?? [];

        return in_array('*', $granted, true) || in_array($permission, $granted, true);
    }
}
