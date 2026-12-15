<?php

namespace App\Core\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A restaurant brand / company. Owns outlets, menu, staff. */
class Tenant extends Model
{
    use HasUlids, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_active' => 'boolean'];
    }

    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }
}
