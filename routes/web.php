<?php

use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::middleware('role:owner')->group(function () {
        Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('products', [ProductController::class, 'store'])->name('products.store');
        Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
    });

    Route::get('pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('sales', [PosController::class, 'store'])->name('sales.store');
    Route::get('sales/{sale}/receipt', [PosController::class, 'receipt'])->name('sales.receipt');

    Route::get('returns', [ReturnController::class, 'index'])->name('returns.index');
    Route::get('returns/create', [ReturnController::class, 'create'])->name('returns.create');
    Route::post('returns', [ReturnController::class, 'store'])->name('returns.store');
    Route::get('returns/{return}', [ReturnController::class, 'show'])->name('returns.show');
    Route::post('returns/{return}/approve', [ReturnController::class, 'approve'])->name('returns.approve');
    Route::post('returns/{return}/reject', [ReturnController::class, 'reject'])->name('returns.reject');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::post('sales/{sale}/void', [SaleController::class, 'void'])->name('sales.void');

    Route::middleware('role:owner,manager')->group(function () {
        Route::inertia('transfers', 'transfers/index')->name('transfers.index');
        Route::inertia('stock/adjust', 'stock/adjust')->name('stock.adjust');
        Route::inertia('diary', 'diary/index')->name('diary.index');
        Route::inertia('reports', 'reports/index')->name('reports.index');
    });

    Route::middleware('role:owner')->group(function () {
        Route::inertia('users', 'users/index')->name('users.index');
    });
});

require __DIR__.'/settings.php';
