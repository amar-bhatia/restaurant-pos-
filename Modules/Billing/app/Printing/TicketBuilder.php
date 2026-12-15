<?php

namespace Modules\Billing\Printing;

use App\Core\Models\Outlet;
use Modules\Billing\Enums\OrderStatus;
use Modules\Billing\Models\Kot;
use Modules\Billing\Models\Order;
use Modules\Setup\Models\Printer;

/** Lays out KOTs, bills and test pages. */
class TicketBuilder
{
    public function kot(Kot $kot, int $paperWidth = 80): Document
    {
        $order = $kot->order()->with(['diningTable', 'captain'])->firstOrFail();
        $doc = Document::forPaper($paperWidth);
        $cancel = $kot->type === 'cancel';

        $doc->center($cancel ? '** CANCELLED **' : 'KOT', bold: true, large: true)
            ->center($kot->station?->name ?? 'Kitchen', bold: true)
            ->rule()
            ->row('KOT #'.$kot->kot_no, $kot->created_at->timezone($this->timezone($order))->format('d/m/y h:i A'), bold: true)
            ->text($order->label(), bold: true, large: true);

        if ($order->captain) {
            $doc->text('Captain: '.$order->captain->name);
        }
        if ($order->pax) {
            $doc->text('Guests: '.$order->pax);
        }

        $doc->rule()->columns([['Item', 0, 'left'], ['Qty', 6, 'right']], bold: true)->rule();

        foreach ($kot->lines as $line) {
            $doc->columns([[$line['name'], 0, 'left'], [$this->qty($line['quantity']), 6, 'right']], bold: true);
            foreach ($line['addons'] ?? [] as $addon) {
                $doc->text('  + '.$addon);
            }
            if (! empty($line['note'])) {
                $doc->text('  >> '.$line['note'], bold: true);
            }
        }

        $doc->rule();
        if ($cancel && $kot->reason) {
            $doc->text('Reason: '.$kot->reason);
        }
        if ($order->notes && ! $cancel) {
            $doc->text('Note: '.$order->notes, bold: true);
        }

        return $doc->feed(2)->cut();
    }

    public function bill(Order $order, int $paperWidth = 80, bool $duplicate = false): Document
    {
        $order->loadMissing(['items', 'payments', 'diningTable', 'captain', 'creator']);
        $outlet = Outlet::withoutGlobalScopes()->findOrFail($order->outlet_id);
        $doc = Document::forPaper($paperWidth);
        $tz = $this->timezone($order);

        $doc->center($outlet->name, bold: true, large: true);
        foreach (array_filter([$outlet->address, trim(($outlet->city ?? '').' '.($outlet->pincode ?? '')), $outlet->phone ? 'Ph: '.$outlet->phone : null]) as $line) {
            $doc->center($line);
        }
        if ($outlet->gstin) {
            $doc->center('GSTIN: '.$outlet->gstin);
        }
        if ($outlet->fssai && $outlet->setting('show_fssai_on_bill')) {
            $doc->center('FSSAI: '.$outlet->fssai);
        }
        if ($header = $outlet->setting('bill_header')) {
            $doc->center($header);
        }

        $doc->rule()
            ->center($outlet->gstin ? 'TAX INVOICE' : 'BILL', bold: true);
        if ($duplicate) {
            $doc->center('(DUPLICATE)');
        }
        $doc->row('Bill No: '.$order->bill_no, ($order->billed_at ?? now())->timezone($tz)->format('d/m/y h:i A'), bold: true)
            ->row($order->label(), $order->pax ? 'Guests: '.$order->pax : '');

        if ($order->customer_name || $order->customer_phone) {
            $doc->text('Customer: '.trim($order->customer_name.' '.$order->customer_phone));
        }
        if ($order->customer_gstin) {
            $doc->text('Customer GSTIN: '.$order->customer_gstin);
        }
        if ($order->captain) {
            $doc->text('Captain: '.$order->captain->name);
        }

        $amountWidth = $doc->columns >= 48 ? 10 : 8;
        $doc->rule()
            ->columns([['Item', 0, 'left'], ['Qty', 5, 'right'], ['Rate', $doc->columns >= 48 ? 9 : 0, 'right'], ['Amount', $amountWidth, 'right']], bold: true)
            ->rule();

        foreach ($order->items as $line) {
            $qty = $line->activeQuantity();
            if ($qty <= 0) {
                continue;
            }
            $amount = $line->is_complimentary ? 'Free' : $this->money((float) $line->line_total);
            $doc->columns([[$line->name, 0, 'left'], [$this->qty($qty), 5, 'right'], [$doc->columns >= 48 ? $this->money((float) $line->unit_price) : '', $doc->columns >= 48 ? 9 : 0, 'right'], [$amount, $amountWidth, 'right']]);
        }

        $doc->rule()->row('Sub Total', $this->money((float) $order->sub_total));
        if ((float) $order->discount_amount > 0) {
            $doc->row('Discount'.($order->discount_type === 'percent' ? ' ('.rtrim(rtrim((string) $order->discount_value, '0'), '.').'%)' : ''), '-'.$this->money((float) $order->discount_amount));
        }
        if ((float) $order->service_charge_amount > 0) {
            $doc->row('Service Charge ('.rtrim(rtrim((string) $order->service_charge_percent, '0'), '.').'%)', $this->money((float) $order->service_charge_amount));
        }
        foreach ($order->tax_breakdown ?? [] as $tax) {
            $doc->row($tax['name'].' @'.rtrim(rtrim(number_format($tax['rate'], 3), '0'), '.').'%', $this->money((float) $tax['amount']));
        }
        if ($order->prices_include_tax && (float) $order->tax_total > 0) {
            $doc->text('(Prices include taxes)');
        }
        if ((float) $order->round_off != 0) {
            $doc->row('Round Off', $this->money((float) $order->round_off));
        }

        $doc->rule('=')->row('TOTAL', 'Rs '.$this->money((float) $order->grand_total), bold: true, large: true)->rule('=');

        if ($order->status === OrderStatus::Settled) {
            foreach ($order->payments as $payment) {
                $doc->row('Paid by '.$payment->method->label(), $this->money((float) $payment->amount));
                if ($payment->tendered && (float) $payment->tendered > (float) $payment->amount) {
                    $doc->row('  Tendered / Change', $this->money((float) $payment->tendered).' / '.$this->money((float) $payment->tendered - (float) $payment->amount));
                }
            }
        }

        if ($footer = $outlet->setting('bill_footer')) {
            $doc->feed()->center($footer);
        }

        return $doc->feed(3)->cut();
    }

    public function testPage(Printer $printer): Document
    {
        return Document::forPaper($printer->paper_width)
            ->center('TEST PRINT', bold: true, large: true)
            ->rule()
            ->text('Printer: '.$printer->name)
            ->text('Address: '.$printer->address.($printer->connection === 'network' ? ':'.$printer->port : ''))
            ->text('Paper:   '.$printer->paper_width.' mm')
            ->text('Time:    '.now()->format('d/m/Y h:i:s A'))
            ->rule()
            ->row('Left', 'Right')
            ->center('If you can read this, printing works.')
            ->feed(3)->cut();
    }

    protected function money(float $amount): string
    {
        return number_format($amount, 2);
    }

    protected function qty(float|string $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 3, '.', ''), '0'), '.');
    }

    protected function timezone(Order $order): string
    {
        return Outlet::withoutGlobalScopes()->find($order->outlet_id)?->timezone ?? config('app.timezone');
    }
}
