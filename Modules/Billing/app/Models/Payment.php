<?php

namespace Modules\Billing\Models;

use App\Core\Tenancy\BelongsToOutlet;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Billing\Enums\PaymentMethod;

/** Money received against an order. A bill can be split across several payments. */
class Payment extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    protected $table = 'payments';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['business_date' => 'date', 'method' => PaymentMethod::class, 'amount' => 'decimal:2', 'tendered' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
