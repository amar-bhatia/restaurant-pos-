<?php

namespace App\Core\Models;

use App\Core\Tenancy\BelongsToOutlet;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Who did what: bill cancellations, reprints, discounts, KOT changes… Created at the outlet. */
class AuditLog extends Model
{
    use BelongsToOutlet, HasUlids, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['properties' => 'array'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
