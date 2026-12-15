<?php

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\Controllers\DayController;
use Modules\Billing\Http\Controllers\OrderController;
use Modules\Billing\Http\Controllers\OrderHistoryController;
use Modules\Billing\Http\Controllers\PosController;
use Modules\Billing\Http\Controllers\PrinterTestController;

// Waiters' phone screen (uses the same JSON endpoints as the billing screen).
Route::get('captain', [PosController::class, 'captain'])->name('captain')->middleware(['can:billing.create', 'can:kot.create']);

// Billing screen and its JSON endpoints.
Route::prefix('pos')->name('pos.')->middleware('can:billing.create')->group(function () {
    Route::get('/', [PosController::class, 'index'])->name('index');
    Route::get('floor', [PosController::class, 'floor'])->name('floor');
    Route::post('quote', [PosController::class, 'quote'])->name('quote');
    Route::get('orders/{order}', [PosController::class, 'show'])->name('orders.show');
    Route::post('items/{item}/availability', [PosController::class, 'availability'])->name('items.availability')->middleware('can:menu.availability');

    Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
    Route::controller(OrderController::class)->prefix('orders/{order}')->name('orders.')->group(function () {
        Route::post('kot', 'kot')->name('kot');
        Route::post('bill', 'bill')->name('bill');
        Route::post('settle', 'settle')->name('settle');
        Route::post('details', 'details')->name('details');
        Route::post('discount', 'discount')->name('discount');
        Route::post('lines/{line}/cancel', 'cancelLine')->name('lines.cancel');
        Route::post('lines/{line}/complimentary', 'complimentary')->name('lines.complimentary');
        Route::post('cancel', 'cancel')->name('cancel');
        Route::post('move', 'move')->name('move');
        Route::post('merge', 'merge')->name('merge');
        Route::post('reopen', 'reopen')->name('reopen');
        Route::post('reprint', 'reprint')->name('reprint');
    });
});

Route::prefix('billing')->name('billing.')->group(function () {
    Route::middleware('can:billing.create')->group(function () {
        Route::get('orders', [OrderHistoryController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderHistoryController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/print', [OrderHistoryController::class, 'print'])->name('orders.print');
    });

    Route::middleware('can:cash.shift')->group(function () {
        Route::get('day', [DayController::class, 'index'])->name('day.index');
        Route::post('day/opening-cash', [DayController::class, 'openingCash'])->name('day.opening-cash');
        Route::post('day/cash', [DayController::class, 'cashEntry'])->name('day.cash');
        Route::post('day/close', [DayController::class, 'close'])->name('day.close');
        Route::get('day/{day}/report', [DayController::class, 'report'])->name('day.report');
    });
});

Route::post('setup/printers/{printer}/test', PrinterTestController::class)->name('setup.printers.test')->middleware('can:settings.manage');
