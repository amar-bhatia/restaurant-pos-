<?php

use Illuminate\Support\Facades\Route;
use Modules\Setup\Http\Controllers\AreaController;
use Modules\Setup\Http\Controllers\OutletController;
use Modules\Setup\Http\Controllers\PrinterController;
use Modules\Setup\Http\Controllers\RoleController;
use Modules\Setup\Http\Controllers\StaffController;
use Modules\Setup\Http\Controllers\StationController;
use Modules\Setup\Http\Controllers\TableController;
use Modules\Setup\Http\Controllers\TaxGroupController;

Route::prefix('setup')->name('setup.')->middleware('can:settings.manage')->group(function () {
    Route::get('outlet', [OutletController::class, 'edit'])->name('outlet.edit');
    Route::put('outlet', [OutletController::class, 'update'])->name('outlet.update');

    Route::resource('areas', AreaController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('tables', TableController::class)->only(['store', 'update', 'destroy']);
    Route::resource('stations', StationController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('printers', PrinterController::class)->except('show');
});

Route::prefix('setup')->name('setup.')->middleware('can:staff.manage')->group(function () {
    Route::resource('staff', StaffController::class)->except('show');
    Route::resource('roles', RoleController::class)->except('show');
});

Route::prefix('setup')->name('setup.')->middleware('can:menu.manage')->group(function () {
    Route::resource('tax-groups', TaxGroupController::class)->except('show');
});
