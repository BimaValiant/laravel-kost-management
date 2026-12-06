<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Invoice;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();

        $contract = $user->contracts()
            ->where('status', Contract::STATUS_ACTIVE)
            ->with('room.property')
            ->latest('start_date')
            ->first();

        $remainingDays = $contract
            ? max(0, (int) now()->startOfDay()->diffInDays($contract->end_date->startOfDay(), false))
            : 0;

        $invoices = Invoice::whereHas('contract', fn ($query) => $query->where('user_id', $user->id))
            ->with('contract.room')
            ->orderByDesc('billing_month')
            ->limit(5)
            ->get();

        $recentComplaints = $user->complaints()
            ->with('room')
            ->latest()
            ->limit(5)
            ->get();

        $unpaidInvoicesQuery = Invoice::whereHas('contract', fn ($query) => $query->where('user_id', $user->id))
            ->whereIn('status', Invoice::PAYABLE_STATUSES);

        $unpaidInvoices = (clone $unpaidInvoicesQuery)->get();

        return view('dashboards.tenant', [
            'contract' => $contract,
            'remainingDays' => $remainingDays,
            'invoices' => $invoices,
            'recentComplaints' => $recentComplaints,
            'unpaidAmount' => $unpaidInvoices->sum(fn (Invoice $invoice) => $invoice->remainingAmount()),
            'unpaidCount' => $unpaidInvoices->count(),
            'activeComplaints' => $user->complaints()
                ->whereIn('status', [Complaint::STATUS_PENDING, Complaint::STATUS_IN_PROGRESS])
                ->count(),
        ]);
    }
}
