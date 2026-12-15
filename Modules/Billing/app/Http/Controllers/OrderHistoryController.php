<?php

namespace Modules\Billing\Http\Controllers;

use App\Core\Support\CurrentContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Billing\Models\BusinessDay;
use Modules\Billing\Models\Kot;
use Modules\Billing\Models\Order;
use Modules\Billing\Printing\TicketBuilder;
use Modules\Billing\Services\BusinessDayService;
use Modules\Billing\Services\PosData;

/** Today's orders (or any past business day), and the printable receipt. */
class OrderHistoryController extends Controller
{
    public function __construct(protected CurrentContext $context) {}

    public function index(Request $request, BusinessDayService $days): View
    {
        $date = $request->query('date');
        $day = $date
            ? BusinessDay::forOutlet()->whereDate('business_date', $date)->latest('opened_at')->first()
            : ($days->open() ?? BusinessDay::forOutlet()->latest('opened_at')->first());

        $orders = $day
            ? Order::where('business_day_id', $day->id)
                ->with(['diningTable', 'payments'])
                ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($q) => $q
                    ->where('bill_no', $term)->orWhere('order_no', $term)->orWhere('customer_phone', 'like', "%{$term}%")->orWhere('customer_name', 'like', "%{$term}%")))
                ->orderByDesc('order_no')
                ->get()
            : collect();

        return view('billing::orders.index', [
            'day' => $day,
            'orders' => $orders,
            'statuses' => PosData::statusOptions(),
        ]);
    }

    public function show(Order $order): View
    {
        $this->ensureOutlet($order);

        return view('billing::orders.show', [
            'order' => $order->load(['items', 'kots.station', 'payments', 'diningTable', 'captain', 'creator']),
        ]);
    }

    /**
     * Tickets for browser printing (80 mm): KOTs (?kots[]=…) and/or the bill (?bill=1, &duplicate=1).
     * Same layout the thermal printers get.
     */
    public function print(Request $request, Order $order, TicketBuilder $tickets): View
    {
        $this->ensureOutlet($order);

        $documents = Kot::where('order_id', $order->id)->whereIn('id', (array) $request->query('kots', []))->orderBy('kot_no')->get()
            ->map(fn (Kot $kot) => $tickets->kot($kot));

        if ($request->boolean('bill') && $order->bill_no) {
            $documents->push($tickets->bill($order, 80, $request->boolean('duplicate')));
        }

        abort_if($documents->isEmpty(), 404, 'Nothing to print.');

        return view('billing::receipts.print', ['documents' => $documents, 'title' => $order->label()]);
    }

    protected function ensureOutlet(Order $order): void
    {
        abort_unless($order->outlet_id === $this->context->outletId, 404);
    }
}
