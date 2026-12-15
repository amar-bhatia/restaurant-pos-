<?php

namespace Modules\Billing\Printing;

use App\Core\Tenancy\TenantScope;
use Illuminate\Support\Collection;
use Modules\Billing\Models\Kot;
use Modules\Billing\Models\Order;
use Modules\Setup\Models\Printer;
use Throwable;

/**
 * Tickets to print for the current request (no background queue).
 *
 * Billing code adds KOTs and bills while it works; once the database transaction has committed, the
 * controller calls flush(). Tickets go straight to the outlet's network printers; anything without a
 * printer, or whose printer could not be reached, is returned so the browser can print it instead.
 */
class TicketSpool
{
    /** @var array<string, Kot> */
    protected array $kots = [];

    protected ?Order $bill = null;

    protected bool $duplicate = false;

    public function __construct(protected TicketBuilder $tickets, protected EscposRenderer $renderer) {}

    public function kot(Kot $kot): void
    {
        $this->kots[$kot->id] = $kot;
    }

    public function bill(Order $order, bool $duplicate = false): void
    {
        $this->bill = $order;
        $this->duplicate = $duplicate;
    }

    /**
     * Print everything collected.
     *
     * @return array{browser_kots: list<string>, browser_bill: bool, duplicate: bool, errors: list<string>}
     */
    public function flush(): array
    {
        $result = ['browser_kots' => [], 'browser_bill' => false, 'duplicate' => $this->duplicate, 'errors' => []];

        foreach ($this->kots as $kot) {
            $printers = $this->printers($kot->outlet_id)
                ->filter(fn (Printer $p) => $kot->station_id ? $p->printsStation($kot->station_id) : $p->prints_bills);

            if ($this->send($printers, fn (Printer $p) => $this->tickets->kot($kot, $p->paper_width), $result['errors'])) {
                $kot->update(['printed_at' => now()]);
            } else {
                $result['browser_kots'][] = $kot->id;
            }
        }

        if ($this->bill) {
            $order = $this->bill;
            $printers = $this->printers($order->outlet_id)->filter(fn (Printer $p) => $p->prints_bills);

            $result['browser_bill'] = ! $this->send($printers, fn (Printer $p) => $this->tickets->bill($order, $p->paper_width, $this->duplicate), $result['errors']);
        }

        $this->kots = [];
        $this->bill = null;
        $this->duplicate = false;

        return $result;
    }

    /** Print a test page now; returns an error message, or null when it printed. */
    public function test(Printer $printer): ?string
    {
        try {
            $this->renderer->print($this->tickets->testPage($printer), $printer);

            return null;
        } catch (Throwable $e) {
            return "Could not reach {$printer->name}: ".$e->getMessage();
        }
    }

    /** True when at least one printer printed the ticket. */
    protected function send(Collection $printers, callable $document, array &$errors): bool
    {
        $printed = false;

        foreach ($printers as $printer) {
            try {
                $this->renderer->print($document($printer), $printer, $printer->copies);
                $printed = true;
            } catch (Throwable) {
                $errors[] = "Printer \"{$printer->name}\" did not respond. Printing from the browser instead.";
            }
        }

        return $printed;
    }

    protected function printers(string $outletId): Collection
    {
        return Printer::withoutGlobalScope(TenantScope::class)->where('outlet_id', $outletId)->where('is_active', true)->get();
    }
}
