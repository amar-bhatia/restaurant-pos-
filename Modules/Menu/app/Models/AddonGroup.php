<?php

namespace Modules\Menu\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Group of add-ons: "Extra toppings", "Choose your dip"… */
class AddonGroup extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $table = 'addon_groups';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [];
    }

    public function addons(): HasMany
    {
        return $this->hasMany(Addon::class)->orderBy('sort_order');
    }

    public function selectionHint(): string
    {
        return match (true) {
            $this->min_select > 0 && $this->max_select > 0 => "Pick {$this->min_select}–{$this->max_select}",
            $this->min_select > 0 => "Pick at least {$this->min_select}",
            $this->max_select > 0 => "Pick up to {$this->max_select}",
            default => 'Optional',
        };
    }
}
