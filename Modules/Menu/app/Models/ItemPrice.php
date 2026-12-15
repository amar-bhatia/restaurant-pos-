<?php

namespace Modules\Menu\Models;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Price override for an outlet / area / order type (null = any). */
class ItemPrice extends Model
{
    use BelongsToTenant, HasUlids, SoftDeletes;

    protected $table = 'item_prices';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }
}
