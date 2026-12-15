<?php

namespace Modules\Billing\Models;

use App\Core\Tenancy\BelongsToOutlet;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A trading day at an outlet. Stays open past midnight until the day end is run. */
class BusinessDay extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    protected $table = 'business_days';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['business_date' => 'date', 'opened_at' => 'datetime', 'closed_at' => 'datetime', 'opening_cash' => 'decimal:2', 'expected_cash' => 'decimal:2', 'counted_cash' => 'decimal:2', 'denominations' => 'array', 'summary' => 'array'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function cashEntries(): HasMany
    {
        return $this->hasMany(CashEntry::class);
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }
}
