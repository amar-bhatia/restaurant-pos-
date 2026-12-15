<?php

namespace Modules\Billing\Models;

use App\Core\Enums\OrderType;
use App\Core\Tenancy\BelongsToOutlet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Billing\Enums\OrderStatus;
use Modules\Setup\Models\DiningTable;

/** A dine-in table, takeaway or delivery order, from first KOT to settled bill. */
class Order extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    protected $table = 'orders';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['business_date' => 'date', 'order_type' => OrderType::class, 'status' => OrderStatus::class, 'prices_include_tax' => 'boolean', 'discount_value' => 'decimal:2', 'service_charge_percent' => 'decimal:2', 'sub_total' => 'decimal:2', 'discount_amount' => 'decimal:2', 'service_charge_amount' => 'decimal:2', 'tax_total' => 'decimal:2', 'tax_breakdown' => 'array', 'round_off' => 'decimal:2', 'grand_total' => 'decimal:2', 'paid_total' => 'decimal:2', 'billed_at' => 'datetime', 'settled_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('created_at')->orderBy('id');
    }

    public function kots(): HasMany
    {
        return $this->hasMany(Kot::class)->orderBy('kot_no');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'table_id')->withTrashed();
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captain_id')->withoutGlobalScopes();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withoutGlobalScopes();
    }

    public function businessDay(): BelongsTo
    {
        return $this->belongsTo(BusinessDay::class);
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->whereIn('status', [OrderStatus::Open, OrderStatus::Billed]);
    }

    public function balanceDue(): string
    {
        return number_format(max(0, (float) $this->grand_total - (float) $this->paid_total), 2, '.', '');
    }

    /** Label used on screens and tickets: table name, or "Pick Up #12". */
    public function label(): string
    {
        return $this->diningTable?->name ? 'Table '.$this->diningTable->name : $this->order_type->label().' #'.$this->order_no;
    }
}
