<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateInvoiceRequest;
use App\Http\Requests\Admin\UpdateInvoiceRequest;
use App\Mail\InvoiceMail;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\AuditLogger;
use App\Services\InvoiceGenerator;
use App\Services\InvoicePdfService;
use App\Services\MidtransPaymentProcessor;
use App\Services\MidtransService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $month = parse_month($request->string('month')->toString());
        $status = $request->string('status')->toString();
        $search = trim((string) $request->string('search'));
        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        $baseQuery = Invoice::with(['contract.user', 'contract.room'])
            ->whereDate('billing_month', $month->toDateString())
            ->when($visiblePropertyIds !== null, fn ($query) => $query->whereHas('contract.room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds)))
            ->when(in_array($status, Invoice::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('contract.user', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('contract.room', fn ($q) => $q->where('room_number', 'like', "%{$search}%"));
                });
            });

        $summaryQuery = clone $baseQuery;
        $invoices = $baseQuery->orderByDesc('due_date')->paginate(20)->withQueryString();

        return view('admin.invoices.index', [
            'invoices' => $invoices,
            'month' => $month->format('Y-m'),
            'status' => $status,
            'search' => $search,
            'totalAmount' => (clone $summaryQuery)->sum('total_amount'),
            'paidAmount' => (float) (clone $summaryQuery)->sum('amount_paid'),
            'unpaidAmount' => (float) (clone $summaryQuery)
                ->whereIn('status', Invoice::PAYABLE_STATUSES)
                ->sum(DB::raw('total_amount - amount_paid')),
        ]);
    }

    public function generate(GenerateInvoiceRequest $request, InvoiceGenerator $generator): RedirectResponse
    {
        $month = $request->validated('month');
        $result = $generator->generate($month, $request->user()->accessiblePropertyIds());

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_GENERATED,
            null,
            sprintf(
                'Generate tagihan %s: %d tagihan baru, %d tagihan dilewati.',
                $result['month']->translatedFormat('F Y'),
                $result['created'],
                $result['skipped'],
            ),
            [],
            [
                'month' => $result['month']->format('Y-m'),
                'created' => $result['created'],
                'skipped' => $result['skipped'],
            ],
        );

        return back()->with(
            'success',
            sprintf(
                'Tagihan %s berhasil dibuat: %d tagihan baru, %d tagihan sudah ada ( dilewati).',
                $result['month']->translatedFormat('F Y'),
                $result['created'],
                $result['skipped'],
            ),
        );
    }

    public function edit(Invoice $invoice): View|RedirectResponse
    {
        if (! $invoice->isPayable()) {
            return back()->with('error', 'Tagihan yang sudah lunas, dibatalkan, atau void tidak dapat diubah.');
        }

        return view('admin.invoices.edit', ['invoice' => $invoice->load('payments')]);
    }

    public function history(Invoice $invoice): View
    {
        $invoice->load(['contract.user', 'contract.room.property', 'payments']);

        return view('admin.invoices.history', [
            'invoice' => $invoice,
            'logs' => $invoice->auditLogs()->with('user')->get(),
        ]);
    }

    public function receipt(Invoice $invoice): View
    {
        $invoice->load(['contract.user', 'contract.room.property', 'payments']);

        return view('invoices.receipt', [
            'invoice' => $invoice,
            'backUrl' => route('admin.invoices.index', ['month' => $invoice->billing_month->format('Y-m')]),
        ]);
    }

    public function pdf(Invoice $invoice, InvoicePdfService $pdf): Response
    {
        $invoice->load(['contract.user', 'contract.room.property', 'payments']);

        return response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$invoice->invoice_number.'.pdf"',
        ]);
    }

    public function email(Invoice $invoice): RedirectResponse
    {
        $invoice->loadMissing('contract.user');
        $recipient = trim((string) $invoice->contract->user->email);

        if ($recipient === '') {
            return back()->with('error', 'Penghuni belum memiliki alamat email.');
        }

        try {
            Mail::to($recipient)->send(new InvoiceMail($invoice));
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Email tagihan gagal dikirim: '.$exception->getMessage());
        }

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_EMAIL_SENT,
            $invoice,
            "Tagihan {$invoice->invoice_number} dikirim ke email {$recipient}.",
            [],
            ['email' => $recipient],
        );

        return back()->with('success', 'Tagihan berhasil dikirim ke '.$recipient.'.');
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        if (! $invoice->isPayable()) {
            return back()->with('error', 'Tagihan yang sudah lunas, dibatalkan, atau void tidak dapat diubah.');
        }

        $data = $request->validated();
        $data['total_amount'] = (float) $invoice->base_amount + (float) $data['additional_fee'];

        // Nominal berubah berarti Snap token/order lama sudah tidak valid:
        // nominal di sisi Midtrans tidak akan sinkron dan webhook menolak gross_amount.
        // Reset agar pembayaran berikutnya membuat transaksi Midtrans baru.
        $amountChanged = (int) round((float) $invoice->total_amount) !== (int) round((float) $data['total_amount']);

        if ($amountChanged) {
            $data['midtrans_snap_token'] = null;
            $data['midtrans_order_id'] = null;
        }

        $invoice->update($data);

        // Bila tagihan sudah menerima pembayaran sebagian, perubahan total
        // dapat membuatnya lunas atau mengubah sisa tagihan.
        if ((float) $invoice->amount_paid > 0) {
            $invoice->refreshPaymentStatus();
            $invoice->refresh();
        }

        if ($invoice->wasChanged()) {
            $changes = $invoice->getChanges();
            unset($changes['updated_at']);

            if ($changes !== []) {
                $old = array_intersect_key($invoice->getOriginal(), $changes);

                AuditLogger::record(
                    AuditLog::EVENT_INVOICE_UPDATED,
                    $invoice,
                    "Biaya tagihan {$invoice->invoice_number} diperbarui.",
                    $old,
                    $changes,
                );
            }
        }

        return redirect()->route('admin.invoices.index', ['month' => $invoice->billing_month->format('Y-m')])
            ->with('success', 'Biaya tambahan tagihan berhasil disimpan.');
    }

    public function markAsPaid(Invoice $invoice, NotificationService $notifications): RedirectResponse
    {
        if (! $invoice->isPayable()) {
            return back()->with('error', $invoice->isPaid() ? 'Tagihan ini sudah lunas.' : 'Tagihan ini sudah ditutup.');
        }

        $old = [
            'status' => $invoice->status,
            'amount_paid' => (float) $invoice->amount_paid,
            'paid_at' => $invoice->paid_at?->toDateTimeString(),
        ];

        $remaining = $invoice->remainingAmount();

        if ($remaining > 0) {
            Payment::create([
                'invoice_id' => $invoice->id,
                'amount' => $remaining,
                'status' => Payment::STATUS_SETTLEMENT,
                'payment_type' => 'manual',
                'paid_at' => now(),
                'note' => 'Ditandai lunas oleh '.(auth()->user()?->name ?? 'Admin'),
            ]);
        }

        $invoice->refreshPaymentStatus();
        $invoice->refresh();

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAID_MANUAL,
            $invoice,
            "Tagihan {$invoice->invoice_number} ditandai lunas oleh ".(auth()->user()?->name ?? 'Admin').'.',
            $old,
            [
                'status' => $invoice->status,
                'amount_paid' => (float) $invoice->amount_paid,
                'paid_at' => $invoice->paid_at?->toDateTimeString(),
                'total_amount' => (string) $invoice->total_amount,
            ],
        );

        $notifications->invoicePaid($invoice);

        return back()->with('success', 'Tagihan ditandai lunas.');
    }

    public function recordPayment(Request $request, Invoice $invoice, NotificationService $notifications): RedirectResponse
    {
        if (! $invoice->isPayable()) {
            return back()->with('error', 'Pembayaran tidak dapat dicatat untuk tagihan ini.');
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$invoice->remainingAmount()],
            'payment_type' => ['nullable', 'string', 'max:50'],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $amount = (float) $data['amount'];
        $paidAt = isset($data['paid_at']) ? now()->parse($data['paid_at']) : now();
        $previousStatus = $invoice->status;
        $previousAmountPaid = (float) $invoice->amount_paid;

        Payment::create([
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'status' => Payment::STATUS_SETTLEMENT,
            'payment_type' => $data['payment_type'] ?? 'manual',
            'transaction_id' => $data['transaction_id'] ?? null,
            'paid_at' => $paidAt,
            'note' => $data['note'] ?? null,
        ]);

        $invoice->update([
            'payment_type' => $data['payment_type'] ?? $invoice->payment_type,
            'transaction_id' => $data['transaction_id'] ?? $invoice->transaction_id,
            'settlement_time' => $paidAt,
            // Nominal tagihan berubah, jadi transaksi Snap lama tidak dapat
            // dipakai lagi untuk menagih sisa pembayaran.
            'midtrans_snap_token' => null,
            'midtrans_order_id' => null,
        ]);

        $invoice->refreshPaymentStatus();
        $invoice->refresh();

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAYMENT_RECORDED,
            $invoice,
            sprintf(
                'Pembayaran %s dicatat untuk tagihan %s; status menjadi %s.',
                rupiah($amount),
                $invoice->invoice_number,
                $invoice->statusLabel(),
            ),
            ['status' => $previousStatus, 'amount_paid' => $previousAmountPaid],
            [
                'status' => $invoice->status,
                'amount_paid' => (float) $invoice->amount_paid,
                'payment_type' => $data['payment_type'] ?? 'manual',
                'transaction_id' => $data['transaction_id'] ?? null,
            ],
        );

        if ($invoice->isPaid()) {
            $notifications->invoicePaid($invoice);
        }

        return back()->with('success', 'Pembayaran '.rupiah($amount).' berhasil dicatat.');
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        return $this->close($request, $invoice, Invoice::STATUS_CANCELLED);
    }

    public function void(Request $request, Invoice $invoice): RedirectResponse
    {
        return $this->close($request, $invoice, Invoice::STATUS_VOID);
    }

    public function checkPayment(
        Invoice $invoice,
        MidtransService $midtrans,
        MidtransPaymentProcessor $processor,
    ): RedirectResponse {
        if (! $invoice->midtrans_order_id) {
            return back()->with('error', 'Tagihan ini belum memiliki transaksi Midtrans.');
        }

        if ((string) config('midtrans.server_key', '') === '') {
            return back()->with('error', 'MIDTRANS_SERVER_KEY belum dikonfigurasi.');
        }

        $payload = $midtrans->getTransactionStatus((string) $invoice->midtrans_order_id);

        if ($payload === null) {
            return back()->with('error', 'Status pembayaran tidak dapat diambil dari Midtrans. Coba lagi nanti.');
        }

        if (! $processor->grossAmountMatches($invoice, $payload)) {
            return back()->with('error', 'Nominal pembayaran Midtrans tidak cocok dengan tagihan.');
        }

        $result = $processor->process($invoice->fresh(), $payload, logNoop: false);

        $message = match ($result['outcome']) {
            'paid' => 'Pembayaran terkonfirmasi. Tagihan sudah lunas.',
            'already_paid', 'duplicate' => 'Tagihan sudah lunas.',
            'pending' => 'Pembayaran masih pending di Midtrans.',
            'reversed' => 'Refund/chargeback diproses. Tagihan dikembalikan ke belum lunas.',
            'failed' => 'Pembayaran gagal atau kedaluwarsa.',
            default => 'Status pembayaran diperiksa.',
        };

        return back()->with($result['outcome'] === 'paid' ? 'success' : 'info', $message);
    }

    private function close(Request $request, Invoice $invoice, string $status): RedirectResponse
    {
        if ($invoice->isClosed()) {
            return back()->with('error', 'Tagihan ini sudah ditutup.');
        }

        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan yang sudah lunas tidak dapat dibatalkan. Proses refund terlebih dahulu.');
        }

        if ((float) $invoice->amount_paid > 0) {
            return back()->with('error', 'Tagihan ini sudah memiliki pembayaran. Refund pembayaran sebelum membatalkan tagihan.');
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $previousStatus = $invoice->status;
        $timestampColumn = $status === Invoice::STATUS_CANCELLED ? 'cancelled_at' : 'voided_at';

        $invoice->update([
            'status' => $status,
            'midtrans_snap_token' => null,
            'midtrans_order_id' => null,
            'payment_type' => null,
            'transaction_id' => null,
            'settlement_time' => null,
            $timestampColumn => now(),
            'cancellation_reason' => $data['reason'] ?? null,
        ]);

        AuditLogger::record(
            $status === Invoice::STATUS_CANCELLED
                ? AuditLog::EVENT_INVOICE_CANCELLED
                : AuditLog::EVENT_INVOICE_VOIDED,
            $invoice,
            sprintf(
                'Tagihan %s ditandai %s oleh %s.%s',
                $invoice->invoice_number,
                $status === Invoice::STATUS_CANCELLED ? 'dibatalkan' : 'void',
                auth()->user()?->name ?? 'Admin',
                ! empty($data['reason']) ? ' Alasan: '.$data['reason'] : '',
            ),
            ['status' => $previousStatus],
            [
                'status' => $status,
                'reason' => $data['reason'] ?? null,
            ],
        );

        return back()->with('success', 'Tagihan berhasil ditandai '.Str::headline($status).'.');
    }
}
