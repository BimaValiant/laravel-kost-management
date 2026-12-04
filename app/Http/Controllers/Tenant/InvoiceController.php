<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\AuditLogger;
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
            'unpaidAmount' => $invoices
                ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_OVERDUE])
                ->sum('total_amount'),
        ]);
    }

    public function receipt(Invoice $invoice): View
    {
        $invoice = Invoice::whereKey($invoice->id)
            ->whereHas('contract', fn ($query) => $query->where('user_id', auth()->id()))
            ->with('contract.user', 'contract.room.property')
            ->firstOrFail();

        return view('invoices.receipt', [
            'invoice' => $invoice,
            'backUrl' => route('tenant.invoices.index'),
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

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAYMENT_STARTED,
            $invoice,
            "Pembayaran Midtrans dimulai untuk tagihan {$invoice->invoice_number} (order {$payment['order_id']}).",
            ['status' => $invoice->status],
            ['status' => $invoice->status, 'order_id' => $payment['order_id'], 'total_amount' => (string) $invoice->total_amount],
        );

        return view('tenant.invoices.pay', array_merge([
            'invoice' => $invoice,
        ], $payment));
    }
}
