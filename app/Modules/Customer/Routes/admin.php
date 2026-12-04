<?php

use Illuminate\Support\Facades\Route;
use Modules\Customer\Http\Controllers\Admin\VoucherPrintController;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['web', 'auth'])   // auth = Filament's guard
    ->group(function () {

        // Voucher printing (opens browser print dialog)
        Route::prefix('vouchers')
            ->name('vouchers.')
            ->group(function () {

                // Single voucher — /admin/vouchers/{voucher}/print
                Route::get('/{voucher}/print', [VoucherPrintController::class, 'print'])
                    ->name('print');

                // Batch — /admin/vouchers/print-batch?batch=NOV-2026
                Route::get('/print-batch', [VoucherPrintController::class, 'printBatch'])
                    ->name('print.batch');
            });
    });