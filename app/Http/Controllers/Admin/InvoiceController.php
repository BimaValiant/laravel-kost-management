<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateInvoiceRequest;
use App\Http\Requests\Admin\UpdateInvoiceRequest;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Services\AuditLogger;
use App\Services\InvoiceGenerator;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $month = parse_month($request->string('month')->toString());
        $status = $request->string('status')->toString();
        $search = trim((string) $request->string('search'));

        $baseQuery = Invoice::with(['contract.user', 'contract.room'])
            ->whereDate('billing_month', $month->toDateString())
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
            'paidAmount' => (clone $summaryQuery)->where('status', Invoice::STATUS_PAID)->sum('total_amount'),
            'unpaidAmount' => (clone $summaryQuery)->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_OVERDUE])->sum('total_amount'),
        ]);
    }

    public function generate(GenerateInvoiceRequest $request, InvoiceGenerator $generator): RedirectResponse
    {
        $month = $request->validated('month');
        $result = $generator->generate($month);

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
        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan yang sudah lunas tidak dapat diubah.');
        }

        return view('admin.invoices.edit', ['invoice' => $invoice]);
    }

    public function history(Invoice $invoice): View
    {
        $invoice->load(['contract.user', 'contract.room.property']);

        return view('admin.invoices.history', [
            'invoice' => $invoice,
            'logs' => $invoice->auditLogs()->with('user')->get(),
        ]);
    }

    public function receipt(Invoice $invoice): View
    {
        $invoice->load(['contract.user', 'contract.room.property']);

        return view('invoices.receipt', [
            'invoice' => $invoice,
            'backUrl' => route('admin.invoices.index', ['month' => $invoice->billing_month->format('Y-m')]),
        ]);
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan yang sudah lunas tidak dapat diubah.');
        }

        $data = $request->validated();
        $data['total_amount'] = $invoice->base_amount + $data['additional_fee'];

        // Nominal berubah berarti Snap token/order lama sudah tidak valid:
        // nominal di sisi Midtrans tidak akan sinkron dan webhook menolak gross_amount.
        // Reset agar pembayaran berikutnya membuat transaksi Midtrans baru.
        $amountChanged = (int) round((float) $invoice->total_amount) !== (int) round((float) $data['total_amount']);

        if ($amountChanged) {
            $data['midtrans_snap_token'] = null;
            $data['midtrans_order_id'] = null;
        }

        $invoice->update($data);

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
        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan ini sudah lunas.');
        }

        $old = [
            'status' => $invoice->status,
            'paid_at' => $invoice->paid_at?->toDateTimeString(),
        ];

        $invoice->update([
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
        ]);

        AuditLogger::record(
            AuditLog::EVENT_INVOICE_PAID_MANUAL,
            $invoice,
            "Tagihan {$invoice->invoice_number} ditandai lunas oleh ".(auth()->user()?->name ?? 'Admin').'.',
            $old,
            [
                'status' => $invoice->status,
                'paid_at' => $invoice->paid_at?->toDateTimeString(),
                'total_amount' => (string) $invoice->total_amount,
            ],
        );

        $notifications->invoicePaid($invoice);

        return back()->with('success', 'Tagihan ditandai lunas.');
    }
}
