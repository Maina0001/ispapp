<?php

namespace Modules\Customer\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Billing\Models\Voucher;

class VoucherPrintController extends Controller
{
    public function print(Voucher $voucher)
    {
        return view('customer::vouchers.print', compact('voucher'));
    }

    public function printBatch(Request $request)
    {
        $batchRef = $request->query('batch');

        $vouchers = Voucher::query()
            ->when($batchRef, fn ($q) => $q->where('batch_reference', $batchRef))
            ->where('status', 'unused')
            ->with('plan')
            ->orderBy('code')
            ->limit(200)
            ->get();

        return view('customer::vouchers.print-batch', compact('vouchers', 'batchRef'));
    }
}