<?php

namespace Modules\Billing\Models;

use App\Core\Tenancy\BelongsToOutlet;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An item marked out of stock at an outlet. */
class ItemOutletStatus extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    protected $table = 'item_outlet_status';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['out_of_stock' => 'boolean'];
    }
}
