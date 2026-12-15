<?php

namespace Modules\Menu\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Link: an item offers an add-on group. */
class ItemAddonGroup extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $table = 'item_addon_groups';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [];
    }

    public function addonGroup(): BelongsTo
    {
        return $this->belongsTo(AddonGroup::class);
    }
}
