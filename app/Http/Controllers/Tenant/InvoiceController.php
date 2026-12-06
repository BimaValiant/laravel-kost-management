<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\AuditLogger;
use App\Services\InvoicePdfService;
use App\Services\MidtransPaymentProcessor;
use App\Services\MidtransService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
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
                ->whereIn('status', Invoice::PAYABLE_STATUSES)
                ->sum(fn (Invoice $invoice) => $invoice->remainingAmount()),
        ]);
    }

    public function receipt(Invoice $invoice): View
    {
        $invoice = $this->ownedInvoice($invoice, ['contract.user', 'contract.room.property', 'payments']);

        return view('invoices.receipt', [
            'invoice' => $invoice,
            'backUrl' => route('tenant.invoices.index'),
        ]);
    }

    public function pdf(Invoice $invoice, InvoicePdfService $pdf): Response
    {
        $invoice = $this->ownedInvoice($invoice, ['contract.user', 'contract.room.property', 'payments']);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$invoice->invoice_number.'.pdf"',
        ]);
    }

    public function pay(Invoice $invoice, MidtransService $midtrans): View|RedirectResponse
    {
        $invoice = $this->ownedInvoice($invoice, ['contract.user', 'contract.room.property']);

        if (! $invoice->isPayable()) {
            return back()->with('error', $invoice->isPaid()
                ? 'Tagihan ini sudah lunas.'
                : 'Tagihan ini sudah dibatalkan dan tidak dapat dibayar.');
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

    public function checkPayment(
        Invoice $invoice,
        MidtransService $midtrans,
        MidtransPaymentProcessor $processor,
    ): RedirectResponse {
        $invoice = $this->ownedInvoice($invoice, ['contract.user']);

        if (! $invoice->midtrans_order_id) {
            return back()->with('error', 'Belum ada transaksi pembayaran untuk tagihan ini.');
        }

        if ((string) config('midtrans.server_key', '') === '') {
            return back()->with('error', 'Layanan pembayaran belum dikonfigurasi.');
        }

        $payload = $midtrans->getTransactionStatus((string) $invoice->midtrans_order_id);

        if ($payload === null) {
            return back()->with('error', 'Status pembayaran belum dapat diperiksa. Coba lagi nanti.');
        }

        if (! $processor->grossAmountMatches($invoice, $payload)) {
            return back()->with('error', 'Nominal pembayaran tidak cocok dengan tagihan.');
        }

        $result = $processor->process($invoice->fresh(), $payload, logNoop: false);

        $message = match ($result['outcome']) {
            'paid' => 'Pembayaran terkonfirmasi. Tagihan sudah lunas.',
            'already_paid', 'duplicate' => 'Tagihan sudah lunas.',
            'pending' => 'Pembayaran masih menunggu konfirmasi Midtrans.',
            'reversed' => 'Pembayaran direfund. Tagihan kembali belum lunas.',
            'failed' => 'Pembayaran gagal atau kedaluwarsa. Silakan coba lagi.',
            default => 'Status pembayaran diperiksa.',
        };

        return back()->with($result['outcome'] === 'paid' ? 'success' : 'info', $message);
    }

    /**
     * @param  array<int, string>  $with
     */
    private function ownedInvoice(Invoice $invoice, array $with = []): Invoice
    {
        return Invoice::whereKey($invoice->id)
            ->whereHas('contract', fn ($query) => $query->where('user_id', auth()->id()))
            ->with($with)
            ->firstOrFail();
    }
}
