<?php

use Illuminate\Support\Facades\Route;
use Modules\Menu\Http\Controllers\AddonGroupController;
use Modules\Menu\Http\Controllers\CategoryController;
use Modules\Menu\Http\Controllers\ItemController;
use Modules\Menu\Http\Controllers\MenuImportController;

Route::prefix('menu')->name('menu.')->group(function () {
    Route::middleware('can:menu.view')->group(function () {
        Route::get('items', [ItemController::class, 'index'])->name('items.index');
        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('addon-groups', [AddonGroupController::class, 'index'])->name('addon-groups.index');
    });

    Route::middleware('can:menu.manage')->group(function () {
        Route::resource('items', ItemController::class)->except(['index', 'show']);
        Route::patch('items/{item}/toggle', [ItemController::class, 'toggle'])->name('items.toggle');
        Route::post('categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
        Route::resource('categories', CategoryController::class)->only(['store', 'update', 'destroy']);
        Route::resource('addon-groups', AddonGroupController::class)->except(['index', 'show']);

        Route::get('import', [MenuImportController::class, 'show'])->name('import.show');
        Route::post('import/preview', [MenuImportController::class, 'preview'])->name('import.preview');
        Route::post('import/commit', [MenuImportController::class, 'commit'])->name('import.commit');
        Route::get('import/template', [MenuImportController::class, 'template'])->name('import.template');
        Route::get('export', [MenuImportController::class, 'export'])->name('export');
    });
});
