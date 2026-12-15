<?php

namespace Modules\Billing\Http\Controllers;

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Core\Support\CurrentContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Billing\Models\ItemOutletStatus;
use Modules\Billing\Models\Order;
use Modules\Billing\Services\PosData;
use Modules\Billing\Services\QuoteService;
use Modules\Menu\Models\Item;

/** The billing screen and the read-only data it polls. */
class PosController extends Controller
{
    public function __construct(protected PosData $data, protected CurrentContext $context) {}

    public function index(Request $request): View|RedirectResponse
    {
        // Staff who take orders but don't handle money (captains) get the phone screen.
        if (! $request->user()->can('billing.settle')) {
            return redirect()->route('captain');
        }

        return view('billing::pos.screen', ['screen' => $this->screen($request)]);
    }

    /** Waiters' phone screen: tables → add items → send KOT. Billing stays at the counter. */
    public function captain(Request $request): View
    {
        return view('billing::pos.captain', ['screen' => $this->screen($request)]);
    }

    /** Everything the billing component starts with (both screens share it). */
    protected function screen(Request $request): array
    {
        $outlet = $this->outlet();

        return [
            'catalog' => $this->data->catalog($outlet),
            'floor' => $this->data->floor($outlet),
            'config' => $this->data->config($outlet, $request->user()),
            'openOrderId' => $request->query('order'),
            'routes' => [
                'floor' => route('pos.floor'),
                'quote' => route('pos.quote'),
                'store' => route('pos.orders.store'),
                'show' => route('pos.orders.show', '__ORDER__'),
                'kot' => route('pos.orders.kot', '__ORDER__'),
                'bill' => route('pos.orders.bill', '__ORDER__'),
                'settle' => route('pos.orders.settle', '__ORDER__'),
                'details' => route('pos.orders.details', '__ORDER__'),
                'discount' => route('pos.orders.discount', '__ORDER__'),
                'cancelLine' => route('pos.orders.lines.cancel', ['__ORDER__', '__LINE__']),
                'complimentary' => route('pos.orders.lines.complimentary', ['__ORDER__', '__LINE__']),
                'cancel' => route('pos.orders.cancel', '__ORDER__'),
                'move' => route('pos.orders.move', '__ORDER__'),
                'merge' => route('pos.orders.merge', '__ORDER__'),
                'reopen' => route('pos.orders.reopen', '__ORDER__'),
                'reprint' => route('pos.orders.reprint', '__ORDER__'),
                'availability' => route('pos.items.availability', '__ITEM__'),
            ],
        ];
    }

    public function floor(): JsonResponse
    {
        return response()->json($this->data->floor($this->outlet()));
    }

    public function show(Order $order): JsonResponse
    {
        abort_unless($order->outlet_id === $this->context->outletId, 404);

        return response()->json($this->data->order($order));
    }

    public function quote(Request $request, QuoteService $quotes): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['nullable', 'string'],
            'order_type' => ['required', Rule::enum(OrderType::class)],
            'area_id' => ['nullable', 'string'],
            'lines' => ['array'],
            'lines.*.item_id' => ['required', 'string'],
            'lines.*.variation_id' => ['nullable', 'string'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.addon_ids' => ['array'],
            'discount.type' => ['nullable', Rule::in(['percent', 'amount'])],
            'discount.value' => ['nullable', 'numeric', 'min:0'],
        ]);

        $order = filled($data['order_id'] ?? null) ? Order::forOutlet()->findOrFail($data['order_id']) : null;

        return response()->json($quotes->quote($this->outlet(), $order, $data));
    }

    /** Mark an item out of stock / back in stock at this outlet. */
    public function availability(Item $item): JsonResponse
    {
        $status = ItemOutletStatus::forOutlet()->firstOrNew(['item_id' => $item->id]);
        $status->out_of_stock = ! ($status->exists && $status->out_of_stock);
        $status->save();

        return response()->json(['item_id' => $item->id, 'out_of_stock' => $status->out_of_stock]);
    }

    protected function outlet(): Outlet
    {
        return Outlet::findOrFail($this->context->outletId);
    }
}
