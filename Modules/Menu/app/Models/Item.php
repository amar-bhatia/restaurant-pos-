<?php

namespace Modules\Menu\Models;

use App\Core\Enums\FoodType;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Setup\Models\Station;
use Modules\Setup\Models\TaxGroup;

/** A sellable menu item. */
class Item extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $table = 'menu_items';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean', 'food_type' => FoodType::class];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variations(): HasMany
    {
        return $this->hasMany(ItemVariation::class)->orderBy('sort_order');
    }

    public function addonGroupLinks(): HasMany
    {
        return $this->hasMany(ItemAddonGroup::class)->orderBy('sort_order');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ItemPrice::class);
    }

    public function taxGroup(): BelongsTo
    {
        return $this->belongsTo(TaxGroup::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function hasVariations(): bool
    {
        return $this->variations->isNotEmpty();
    }
}
