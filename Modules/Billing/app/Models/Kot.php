<?php

namespace Modules\Billing\Models;

use App\Core\Tenancy\BelongsToOutlet;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Setup\Models\Station;

/** Kitchen order ticket for one station: new items, or a cancellation slip. */
class Kot extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    protected $table = 'kots';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'printed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class)->withTrashed();
    }
}
