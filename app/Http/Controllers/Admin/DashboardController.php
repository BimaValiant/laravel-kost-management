<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $now = now();
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();

        $roomStatuses = Room::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $income = Invoice::where('status', Invoice::STATUS_PAID)
            ->whereBetween('paid_at', [$monthStart, $monthEnd])
            ->sum('total_amount');

        $expenseTotal = Expense::whereBetween('expense_date', [$monthStart, $monthEnd])
            ->sum('amount');

        $overdueInvoices = Invoice::query()
            ->where(function ($query) use ($now) {
                $query->where('status', Invoice::STATUS_OVERDUE)
                    ->orWhere(function ($query) use ($now) {
                        $query->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIAL])
                            ->whereDate('due_date', '<', $now->toDateString());
                    });
            })
            ->with(['contract.user', 'contract.room.property'])
            ->orderBy('due_date')
            ->limit(10)
            ->get();

        $monthlyCashflow = collect(range(5, 0))->map(function (int $monthsAgo) use ($now) {
            $month = $now->copy()->startOfMonth()->subMonths($monthsAgo);
            $start = $month->copy()->startOfMonth();
            $end = $month->copy()->endOfMonth();

            $monthIncome = (float) Invoice::where('status', Invoice::STATUS_PAID)
                ->whereBetween('paid_at', [$start, $end])
                ->sum('total_amount');

            $monthExpense = (float) Expense::whereBetween('expense_date', [$start, $end])
                ->sum('amount');

            return [
                'label' => $month->translatedFormat('M Y'),
                'income' => $monthIncome,
                'expense' => $monthExpense,
            ];
        })->values();

        return view('admin.dashboard', [
            'totalRooms' => $roomStatuses->sum(),
            'occupiedRooms' => $roomStatuses->get(Room::STATUS_OCCUPIED, 0),
            'availableRooms' => $roomStatuses->get(Room::STATUS_AVAILABLE, 0),
            'bookedRooms' => $roomStatuses->get(Room::STATUS_BOOKED, 0),
            'maintenanceRooms' => $roomStatuses->get(Room::STATUS_MAINTENANCE, 0),
            'income' => $income,
            'expenseTotal' => $expenseTotal,
            'profit' => $income - $expenseTotal,
            'activeContracts' => Contract::where('status', Contract::STATUS_ACTIVE)->count(),
            'tenantCount' => User::where('role', User::ROLE_TENANT)->count(),
            'overdueInvoices' => $overdueInvoices,
            'monthlyCashflow' => $monthlyCashflow,
            'currentMonth' => $now,
        ]);
    }
}
