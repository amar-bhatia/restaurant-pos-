<?php

namespace Modules\Billing\Models;

use App\Core\Tenancy\BelongsToOutlet;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A line on an order. Frozen (name, price, taxes) at the moment it is added; immutable once sent in a KOT, except for cancellation. */
class OrderItem extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    protected $table = 'order_items';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'cancelled_quantity' => 'decimal:3', 'unit_price' => 'decimal:2', 'addons' => 'array', 'taxes' => 'array', 'discount_percent' => 'decimal:2', 'is_complimentary' => 'boolean', 'line_total' => 'decimal:2', 'taxable_amount' => 'decimal:2', 'tax_amount' => 'decimal:2'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function kot(): BelongsTo
    {
        return $this->belongsTo(Kot::class);
    }

    /** Quantity still billed: ordered minus cancelled. */
    public function activeQuantity(): float
    {
        return round((float) $this->quantity - (float) $this->cancelled_quantity, 3);
    }

    public function isSent(): bool
    {
        return $this->kot_id !== null;
    }
}
