<?php

namespace Modules\Billing\Http\Controllers;

use App\Core\Enums\OrderType;
use App\Core\Support\Audit;
use App\Core\Support\CurrentContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Billing\Enums\OrderStatus;
use Modules\Billing\Enums\PaymentMethod;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\OrderItem;
use Modules\Billing\Printing\TicketSpool;
use Modules\Billing\Services\OrderService;
use Modules\Billing\Services\PosData;
use Modules\Setup\Models\DiningTable;

/**
 * Billing actions from the POS screen. JSON in, the updated order out.
 * Tickets print once the transaction has committed. Anything no printer took comes back as `print_url`,
 * a page the billing screen opens for browser printing.
 */
class OrderController extends Controller
{
    public function __construct(
        protected OrderService $orders,
        protected PosData $data,
        protected TicketSpool $spool,
        protected CurrentContext $context,
    ) {}

    /** New order, optionally sending KOT / printing the bill / settling in the same step (quick billing). */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('billing.create');

        $data = $request->validate([
            'order_type' => ['required', Rule::enum(OrderType::class)],
            'table_id' => ['nullable', 'string'],
            'action' => ['required', Rule::in(['save', 'kot', 'bill', 'settle'])],
            ...$this->detailRules(),
            ...$this->lineRules(),
            ...$this->paymentRules(required: $request->input('action') === 'settle'),
            'discount.type' => ['nullable', Rule::in(['percent', 'amount'])],
            'discount.value' => ['nullable', 'numeric', 'min:0'],
            'discount.reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->authorizeAction($data['action']);
        $user = $request->user();

        // All or nothing: a failed payment must not leave a half-made order on the floor.
        $order = DB::transaction(function () use ($data, $user, $request) {
            $order = $this->orders->open($data, $user);
            $this->orders->addLines($order, $data['lines'] ?? [], $user);

            if (! empty($data['discount']['type']) && (float) ($data['discount']['value'] ?? 0) > 0) {
                Gate::authorize('billing.discount');
                $this->orders->applyDiscount($order, $data['discount']['type'], (float) $data['discount']['value'], $data['discount']['reason'] ?? null, $user);
            }

            return $this->runAction($order, $data['action'], $data, $request);
        });

        return $this->respond($order, 201);
    }

    /** Add lines to a running order and send them to the kitchen (or just save them). */
    public function kot(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        $data = $request->validate([...$this->detailRules(), ...$this->lineRules(), 'action' => ['nullable', Rule::in(['save', 'kot'])]]);
        $action = $data['action'] ?? 'kot';
        $this->authorizeAction($action);

        return $this->respond(DB::transaction(function () use ($order, $data, $action, $request) {
            $this->orders->updateDetails($order, $data);
            $this->orders->addLines($order, $data['lines'] ?? [], $request->user());

            return $this->runAction($order, $action, $data, $request);
        }));
    }

    public function bill(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        Gate::authorize('billing.create');
        $data = $request->validate([...$this->detailRules(), ...$this->lineRules()]);

        return $this->respond(DB::transaction(function () use ($order, $data, $request) {
            if ($order->status === OrderStatus::Open) {
                $this->orders->updateDetails($order, $data);
                $this->orders->addLines($order, $data['lines'] ?? [], $request->user());
            }

            return $this->runAction($order, 'bill', $data, $request);
        }));
    }

    public function settle(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        Gate::authorize('billing.settle');
        $data = $request->validate([...$this->detailRules(), ...$this->lineRules(), ...$this->paymentRules(required: true)]);

        return $this->respond(DB::transaction(function () use ($order, $data, $request) {
            if ($order->status === OrderStatus::Open) {
                $this->orders->updateDetails($order, $data);
                $this->orders->addLines($order, $data['lines'] ?? [], $request->user());
            }

            return $this->runAction($order, 'settle', $data, $request);
        }));
    }

    public function details(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        $this->orders->updateDetails($order, $request->validate($this->detailRules()));

        return $this->respond($order);
    }

    public function discount(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        Gate::authorize('billing.discount');

        $data = $request->validate([
            'type' => ['nullable', Rule::in(['percent', 'amount'])],
            'value' => ['required', 'numeric', 'min:0'],
            'reason' => [Rule::requiredIf(fn () => (float) $request->input('value') > 0), 'nullable', 'string', 'max:255'],
        ], ['reason.required' => 'Give a reason for the discount.']);

        $this->orders->applyDiscount($order, $data['type'] ?? null, (float) $data['value'], $data['reason'] ?? null, $request->user());

        return $this->respond($order);
    }

    public function cancelLine(Request $request, Order $order, OrderItem $line): JsonResponse
    {
        $this->ensureOutlet($order);

        if ($line->isSent()) {
            Gate::authorize('kot.cancel');
        }

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'reason' => [Rule::requiredIf($line->isSent()), 'nullable', 'string', 'max:255'],
        ], ['reason.required' => 'Say why the item is being cancelled (it prints on the kitchen slip).']);

        $this->orders->cancelLine($order, $line, (float) $data['quantity'], $data['reason'] ?? '', $request->user());

        return $this->respond($order->refresh());
    }

    public function complimentary(Request $request, Order $order, OrderItem $line): JsonResponse
    {
        $this->ensureOutlet($order);
        Gate::authorize('billing.complimentary');

        $this->orders->setComplimentary($order, $line, $request->boolean('complimentary'), $request->user());

        return $this->respond($order);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);

        // Cancelling an order that only has unsent items is just clearing the screen; anything that
        // reached the kitchen or was billed needs the cancel right and a reason.
        $needsRight = $order->status === OrderStatus::Billed || $order->kots()->exists();
        if ($needsRight) {
            Gate::authorize('billing.cancel');
        }

        $data = $request->validate(['reason' => [Rule::requiredIf($needsRight), 'nullable', 'string', 'max:255']], ['reason.required' => 'Give a reason for cancelling.']);
        $this->orders->cancel($order, $data['reason'] ?? 'Cleared before sending', $request->user());

        return $this->respond($order);
    }

    public function move(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        Gate::authorize('tables.manage');

        $table = DiningTable::forOutlet()->findOrFail($request->validate(['table_id' => ['required', 'string']])['table_id']);
        $this->orders->moveTable($order, $table, $request->user());

        return $this->respond($order);
    }

    public function merge(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        Gate::authorize('tables.manage');

        $source = Order::forOutlet()->findOrFail($request->validate(['source_order_id' => ['required', 'string']])['source_order_id']);
        $this->orders->merge($order, $source, $request->user());

        return $this->respond($order);
    }

    public function reopen(Request $request, Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        Gate::authorize('billing.modify_printed');

        $this->orders->reopen($order, $request->user(), $request->input('reason'));

        return $this->respond($order);
    }

    /** Print the bill again, marked DUPLICATE. */
    public function reprint(Order $order): JsonResponse
    {
        $this->ensureOutlet($order);
        Gate::authorize('billing.reprint');
        abort_if($order->bill_no === null, 422, 'This order has no bill yet.');

        Audit::log('bill.reprinted', $order, null, ['bill_no' => $order->bill_no]);

        $this->spool->bill($order, duplicate: true);

        return $this->respond($order);
    }

    protected function runAction(Order $order, string $action, array $data, Request $request): Order
    {
        $user = $request->user();

        match ($action) {
            'save' => null,
            'kot' => $this->orders->sendKot($order, $user),
            'bill' => $this->orders->bill($order, $user),
            'settle' => $this->orders->settle($order, $data['payments'], $user),
        };

        return $order;
    }

    /** Prints what this request produced, then returns the order (and a browser-print page if needed). */
    protected function respond(Order $order, int $status = 200): JsonResponse
    {
        $print = $this->spool->flush();
        $needsBrowser = $print['browser_kots'] || $print['browser_bill'];

        return response()->json([
            'order' => $this->data->order($order->refresh()),
            'print_url' => $needsBrowser ? route('billing.orders.print', array_filter([
                $order,
                'kots' => $print['browser_kots'] ?: null,
                'bill' => $print['browser_bill'] ? 1 : null,
                'duplicate' => $print['browser_bill'] && $print['duplicate'] ? 1 : null,
            ])) : null,
            'print_errors' => array_values(array_unique($print['errors'])),
        ], $status);
    }

    protected function authorizeAction(string $action): void
    {
        match ($action) {
            'kot' => Gate::authorize('kot.create'),
            'settle' => Gate::authorize('billing.settle'),
            default => Gate::authorize('billing.create'),
        };
    }

    protected function ensureOutlet(Order $order): void
    {
        abort_unless($order->outlet_id === $this->context->outletId, 404);
    }

    protected function detailRules(): array
    {
        return [
            'pax' => ['nullable', 'integer', 'min:1', 'max:500'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'customer_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{6,20}$/'],
            'customer_address' => ['nullable', 'string', 'max:255'],
            'customer_gstin' => ['nullable', 'string', 'size:15'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function lineRules(): array
    {
        return [
            'lines' => ['array', 'max:200'],
            'lines.*.item_id' => ['required', 'string'],
            'lines.*.variation_id' => ['nullable', 'string'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'lines.*.addon_ids' => ['array'],
            'lines.*.addon_ids.*' => ['string'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function paymentRules(bool $required): array
    {
        return [
            'payments' => [$required ? 'required' : 'nullable', 'array', 'min:1', 'max:10'],
            'payments.*.method' => ['required', Rule::enum(PaymentMethod::class)],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.tendered' => ['nullable', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
