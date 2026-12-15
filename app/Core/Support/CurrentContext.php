<?php

namespace App\Core\Support;

/**
 * The tenant and outlet the current request / command acts for.
 *
 * Resolved from the signed-in user (and, for staff covering every outlet, the outlet picked in the session).
 */
class CurrentContext
{
    public function __construct(
        public ?string $tenantId = null,
        public ?string $outletId = null,
    ) {}

    public function set(?string $tenantId, ?string $outletId = null): void
    {
        $this->tenantId = $tenantId;
        $this->outletId = $outletId;
    }

    public function clear(): void
    {
        $this->set(null, null);
    }

    public function hasTenant(): bool
    {
        return $this->tenantId !== null;
    }

    /** Run a callback acting as another tenant/outlet, then restore. */
    public function actingAs(?string $tenantId, ?string $outletId, callable $callback): mixed
    {
        [$t, $o] = [$this->tenantId, $this->outletId];
        $this->set($tenantId, $outletId);

        try {
            return $callback();
        } finally {
            $this->set($t, $o);
        }
    }
}
