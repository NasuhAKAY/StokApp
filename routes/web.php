<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImportController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'create'])->name('login');
    Route::post('login', [AuthController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/', function () {
        return view('welcome');
    })->name('home');

    Route::get('products/import', [ProductImportController::class, 'index'])->name('products.import.index');
    Route::get('products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
    Route::post('products/import/preview', [ProductImportController::class, 'preview'])->name('products.import.preview');
    Route::get('products/import/preview/{token}', [ProductImportController::class, 'showPreview'])->name('products.import.preview.show');
    Route::post('products/import/preview/{token}/confirm', [ProductImportController::class, 'confirm'])->name('products.import.preview.confirm');

    Route::resource('products', ProductController::class)
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);

    Route::post('products/{product}/stock-adjustments', [ProductController::class, 'storeStockAdjustment'])
        ->name('products.stock-adjustments.store');

    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/create', [OrderController::class, 'create'])->name('orders.create');
    Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
    Route::get('orders/pack', [OrderController::class, 'packSearch'])->name('orders.pack.search');
    Route::post('orders/pack', [OrderController::class, 'lookupPack'])->name('orders.pack.lookup');
    Route::get('orders/{order}/pack', [OrderController::class, 'pack'])->name('orders.pack');
    Route::post('orders/{order}/pack/scan', [OrderController::class, 'scan'])->name('orders.pack.scan');
    Route::post('orders/{order}/pack/close', [OrderController::class, 'closePack'])->name('orders.pack.close');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

    Route::post('logout', [AuthController::class, 'destroy'])->name('logout');
});
