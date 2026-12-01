<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\MidtransService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use RuntimeException;

class InvoiceController extends Controller
{
    public function index(): View
    {
        $invoices = Invoice::whereHas('contract', fn ($query) => $query->where('user_id', auth()->id()))
            ->with('contract.room.property')
            ->orderByDesc('billing_month')
            ->get();

        return view('tenant.invoices.index', [
            'invoices' => $invoices,
            'unpaidAmount' => $invoices->where('status', Invoice::STATUS_UNPAID)
                ->sum('total_amount'),
        ]);
    }

    public function pay(Invoice $invoice, MidtransService $midtrans): View|RedirectResponse
    {
        $invoice = Invoice::whereKey($invoice->id)
            ->whereHas('contract', fn ($query) => $query->where('user_id', auth()->id()))
            ->with('contract.user', 'contract.room.property')
            ->firstOrFail();

        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan ini sudah lunas.');
        }

        try {
            $payment = $midtrans->createSnapTransaction($invoice);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return view('tenant.invoices.pay', array_merge([
            'invoice' => $invoice,
        ], $payment));
    }
}
