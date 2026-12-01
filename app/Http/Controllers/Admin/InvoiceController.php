<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateInvoiceRequest;
use App\Http\Requests\Admin\UpdateInvoiceRequest;
use App\Models\Invoice;
use App\Services\InvoiceGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $month = parse_month($request->string('month')->toString());
        $status = $request->string('status')->toString();

        $query = Invoice::with(['contract.user', 'contract.room'])
            ->whereDate('billing_month', $month->toDateString());

        if (in_array($status, Invoice::STATUSES, true)) {
            $query->where('status', $status);
        }

        $invoices = $query->orderByDesc('due_date')->get();

        return view('admin.invoices.index', [
            'invoices' => $invoices,
            'month' => $month->format('Y-m'),
            'status' => $status,
            'totalAmount' => $invoices->sum('total_amount'),
            'paidAmount' => $invoices->where('status', Invoice::STATUS_PAID)->sum('total_amount'),
            'unpaidAmount' => $invoices->where('status', Invoice::STATUS_UNPAID)->sum('total_amount'),
        ]);
    }

    public function generate(GenerateInvoiceRequest $request, InvoiceGenerator $generator): RedirectResponse
    {
        $month = $request->validated('month');
        $result = $generator->generate($month);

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

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan yang sudah lunas tidak dapat diubah.');
        }

        $data = $request->validated();
        $data['total_amount'] = $invoice->base_amount + $data['additional_fee'];

        $invoice->update($data);

        return redirect()->route('admin.invoices.index', ['month' => $invoice->billing_month->format('Y-m')])
            ->with('success', 'Biaya tambahan tagihan berhasil disimpan.');
    }

    public function markAsPaid(Invoice $invoice): RedirectResponse
    {
        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan ini sudah lunas.');
        }

        $invoice->update([
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
        ]);

        return back()->with('success', 'Tagihan ditandai lunas.');
    }
}
