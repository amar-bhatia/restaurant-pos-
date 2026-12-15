<?php

namespace Modules\Billing\Http\Controllers;

use App\Core\Support\CurrentContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Billing\Models\BusinessDay;
use Modules\Billing\Models\CashEntry;
use Modules\Billing\Models\Order;
use Modules\Billing\Services\BusinessDayService;

/** Cash drawer during the day, and the day end (Z report). */
class DayController extends Controller
{
    public function __construct(protected BusinessDayService $days) {}

    public function index(): View
    {
        $day = $this->days->open();

        return view('billing::day.index', [
            'day' => $day,
            'summary' => $day ? $this->days->summary($day) : null,
            'running' => $day ? Order::where('business_day_id', $day->id)->running()->with('diningTable')->orderBy('order_no')->get() : collect(),
            'cashEntries' => $day ? CashEntry::where('business_day_id', $day->id)->latest()->get() : collect(),
            'denominations' => BusinessDayService::DENOMINATIONS,
            'recent' => BusinessDay::forOutlet()->whereNotNull('closed_at')->latest('closed_at')->limit(10)->get(),
        ]);
    }

    public function openingCash(Request $request): RedirectResponse
    {
        Gate::authorize('cash.shift');
        $data = $request->validate(['opening_cash' => ['required', 'numeric', 'min:0', 'max:10000000']]);

        $day = $this->days->current($request->user());
        $day->update(['opening_cash' => $data['opening_cash']]);

        return back()->with('success', 'Opening cash set to ₹'.number_format($data['opening_cash'], 2).'.');
    }

    public function cashEntry(Request $request): RedirectResponse
    {
        Gate::authorize('cash.inout');

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(CashEntry::TYPES))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        CashEntry::create($data + [
            'business_day_id' => $this->days->current($request->user())->id,
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', CashEntry::TYPES[$data['type']].' of ₹'.number_format($data['amount'], 2).' recorded.');
    }

    public function close(Request $request): RedirectResponse
    {
        Gate::authorize('cash.day_end');

        $data = $request->validate([
            'denominations' => ['array'],
            'denominations.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $day = $this->days->open() ?? abort(422, 'There is no open day to close.');
        $day = $this->days->close($day, array_map('intval', array_filter($data['denominations'] ?? [], fn ($v) => $v !== null)), $request->user(), $data['note'] ?? null);

        return redirect()->route('billing.day.report', $day)->with('success', 'Day closed. Here is the day-end report.');
    }

    /** Printable Z report of a closed day. */
    public function report(BusinessDay $day): View
    {
        abort_unless($day->outlet_id === app(CurrentContext::class)->outletId, 404);

        return view('billing::day.report', [
            'day' => $day,
            'summary' => $day->summary ?? $this->days->summary($day),
        ]);
    }
}
