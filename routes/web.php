<?php

use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [ReportController::class, 'dashboard'])->name('dashboard');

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

    Route::middleware('role:owner,manager')->group(function () {
        Route::get('sales/paper', [PosController::class, 'paperPage'])->name('sales.paper');
        Route::post('sales/paper', [PosController::class, 'paperStore'])->name('sales.paper.store');
    });

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::post('sales/{sale}/void', [SaleController::class, 'void'])->name('sales.void');
    Route::post('sales/{sale}/gcash-photo', [SaleController::class, 'addGcashPhoto'])->name('sales.gcash-photo.store');
    Route::get('sales/{sale}/gcash-photo', [SaleController::class, 'gcashPhoto'])->name('sales.gcash-photo');

    Route::middleware('role:owner,manager')->group(function () {
        Route::get('transfers', [TransferController::class, 'index'])->name('transfers.index');
        Route::get('transfers/create', [TransferController::class, 'create'])->name('transfers.create');
        Route::post('transfers', [TransferController::class, 'store'])->name('transfers.store');
        Route::get('transfers/{transfer}', [TransferController::class, 'show'])->name('transfers.show');
        Route::post('transfers/{transfer}/receive', [TransferController::class, 'receive'])->name('transfers.receive');
        Route::post('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel');
        Route::get('stock/adjust', [StockController::class, 'adjustPage'])->name('stock.adjust');
        Route::post('stock/adjust', [StockController::class, 'adjust'])->name('stock.adjust.store');
        Route::get('diary', [StockController::class, 'diary'])->name('diary.index');
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');

        Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index');
        Route::post('cash-outs/{movement}/approve', [ShiftController::class, 'approveCashOut'])->name('cash-outs.approve');
        Route::post('cash-outs/{movement}/reject', [ShiftController::class, 'rejectCashOut'])->name('cash-outs.reject');
        Route::get('cash-outs/{movement}/photo', [ShiftController::class, 'photo'])->name('cash-outs.photo');
        Route::get('gcash', [ShiftController::class, 'gcash'])->name('gcash.index');
        Route::post('gcash/sales/{sale}', [ShiftController::class, 'checkSale'])->name('gcash.sale');
        Route::post('gcash/returns/{return}', [ShiftController::class, 'checkReturn'])->name('gcash.return');
    });

    // every role: own shift only (checked in the controller and service)
    Route::post('shifts', [ShiftController::class, 'open'])->name('shifts.open');
    Route::get('shifts/{shift}', [ShiftController::class, 'show'])->name('shifts.show');
    Route::post('shifts/{shift}/close', [ShiftController::class, 'close'])->name('shifts.close');
    Route::post('shifts/{shift}/cash-in', [ShiftController::class, 'cashIn'])->name('shifts.cash-in');
    Route::post('shifts/{shift}/cash-out', [ShiftController::class, 'cashOut'])->name('shifts.cash-out');

    Route::middleware('role:owner')->group(function () {
        Route::post('shifts/{shift}/notes', [ShiftController::class, 'note'])->name('shifts.notes');
        Route::get('branches', [ShiftController::class, 'branches'])->name('branches.index');
        Route::put('branches', [ShiftController::class, 'saveBranches'])->name('branches.update');
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    });
});

require __DIR__.'/settings.php';
