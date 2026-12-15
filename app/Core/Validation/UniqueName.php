<?php

namespace App\Core\Validation;

use App\Core\Support\CurrentContext;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Case-insensitive uniqueness within the current tenant (or outlet), ignoring soft-deleted rows.
 * Behaves the same on MySQL (case-insensitive collation) and SQLite (case-sensitive).
 *
 *   new UniqueName('stations')                    // unique per tenant
 *   (new UniqueName('areas'))->perOutlet()        // unique per outlet
 *   (new UniqueName('menu_items', 'short_code'))->ignore($item->id)
 */
class UniqueName implements ValidationRule
{
    protected ?string $ignoreId = null;

    protected bool $perOutlet = false;

    protected bool $includingDeleted = false;

    public function __construct(protected string $table, protected string $column = 'name') {}

    public function ignore(?string $id): static
    {
        $this->ignoreId = $id;

        return $this;
    }

    /** Also count soft-deleted rows, for columns whose database unique index still covers them. */
    public function includingDeleted(): static
    {
        $this->includingDeleted = true;

        return $this;
    }

    public function perOutlet(): static
    {
        $this->perOutlet = true;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $context = app(CurrentContext::class);

        $taken = DB::table($this->table)
            ->where('tenant_id', $context->tenantId)
            ->when($this->perOutlet, fn ($q) => $q->where('outlet_id', $context->outletId))
            ->when(! $this->includingDeleted, fn ($q) => $q->whereNull('deleted_at'))
            ->when($this->ignoreId, fn ($q) => $q->where('id', '!=', $this->ignoreId))
            ->whereRaw("LOWER({$this->column}) = ?", [mb_strtolower(trim((string) $value))])
            ->exists();

        if ($taken) {
            $fail("This {$this->label($attribute)} is already in use.");
        }
    }

    protected function label(string $attribute): string
    {
        return str_replace('_', ' ', $attribute);
    }
}
