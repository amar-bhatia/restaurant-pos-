<?php

namespace Modules\Billing\Models;

use App\Core\Tenancy\BelongsToOutlet;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Cash put into or taken out of the drawer during the day (float, petty expenses, owner withdrawal). */
class CashEntry extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    protected $table = 'cash_entries';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public const TYPES = ['in' => 'Cash in', 'out' => 'Cash out', 'expense' => 'Expense'];

    public function businessDay(): BelongsTo
    {
        return $this->belongsTo(BusinessDay::class);
    }

    /** Effect on the drawer: + for cash in, − for cash out and expenses. */
    public function signedAmount(): float
    {
        return $this->type === 'in' ? (float) $this->amount : -(float) $this->amount;
    }
}
