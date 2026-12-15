<?php

namespace Modules\Billing\Enums;

enum OrderStatus: string
{
    /** Taking orders; KOTs being sent. */
    case Open = 'open';
    /** Bill printed, waiting for payment. */
    case Billed = 'billed';
    /** Paid in full (or settled as due). Table is free again. */
    case Settled = 'settled';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Running',
            self::Billed => 'Bill printed',
            self::Settled => 'Settled',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isRunning(): bool
    {
        return $this === self::Open || $this === self::Billed;
    }
}
