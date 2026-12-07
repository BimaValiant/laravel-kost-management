<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentHistoryPdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(): View
    {
        $payments = $this->payments();

        return view('tenant.payments.index', [
            'payments' => $payments,
            'totalPaid' => (float) $payments->where('status', Payment::STATUS_SETTLEMENT)->sum('amount'),
            'totalRefunded' => (float) $payments->where('status', Payment::STATUS_REFUND)->sum('amount'),
        ]);
    }

    public function pdf(PaymentHistoryPdfService $pdf): Response
    {
        return response($pdf->render(auth()->user(), $this->payments()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="riwayat-pembayaran.pdf"',
        ]);
    }

    /**
     * @return Collection<int, Payment>
     */
    private function payments()
    {
        return Payment::whereHas('invoice.contract', fn ($query) => $query->where('user_id', auth()->id()))
            ->with('invoice.contract.room.property')
            ->latest('paid_at')
            ->latest('id')
            ->get();
    }
}
