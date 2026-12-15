<?php

namespace Modules\Billing\Http\Controllers;

use App\Core\Support\CurrentContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Modules\Billing\Printing\TicketSpool;
use Modules\Setup\Models\Printer;

class PrinterTestController extends Controller
{
    public function __invoke(Printer $printer, TicketSpool $spool, CurrentContext $context): RedirectResponse
    {
        abort_unless($printer->outlet_id === $context->outletId, 404);

        $error = $spool->test($printer);

        return $error
            ? back()->with('error', $error.'. Check the printer is on and the address is right.')
            : back()->with('success', "Test page printed on {$printer->name}.");
    }
}
