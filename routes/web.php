<?php

use App\Http\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');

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
