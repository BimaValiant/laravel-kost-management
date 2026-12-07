<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $month = parse_month($request->string('month')->toString());
        $selectedProperty = $request->integer('property_id');
        $user = $request->user();

        if ($selectedProperty && ! $user->canAccessProperty($selectedProperty)) {
            abort(403, 'Anda tidak memiliki akses ke properti ini.');
        }

        return view('admin.reports.index', array_merge($this->report($month, $selectedProperty, $user), [
            'month' => $month->format('Y-m'),
            'properties' => Property::query()->visibleTo($user)->orderBy('name')->get(['id', 'name']),
            'selectedProperty' => $selectedProperty,
        ]));
    }

    public function export(Request $request): StreamedResponse
    {
        $month = parse_month($request->string('month')->toString());
        $selectedProperty = $request->integer('property_id');
        $user = $request->user();

        if ($selectedProperty && ! $user->canAccessProperty($selectedProperty)) {
            abort(403, 'Anda tidak memiliki akses ke properti ini.');
        }

        $data = $this->report($month, $selectedProperty, $user);
        $filename = 'arus-kas-'.$month->format('Y-m').'.csv';

        return response()->streamDownload(function () use ($data) {
            echo "\xEF\xBB\xBF";
            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['Ringkasan per properti']);
            fputcsv($handle, ['Properti', 'Kamar', 'Terisi', 'Okupansi %', 'Pendapatan', 'Piutang', 'Pengeluaran', 'Laba']);

            foreach ($data['summaries'] as $summary) {
                fputcsv($handle, [
                    $summary['property'],
                    $summary['total_rooms'],
                    $summary['occupied_rooms'],
                    $summary['occupancy_rate'],
                    $summary['income'],
                    $summary['receivable'],
                    $summary['expense'],
                    $summary['profit'],
                ]);
            }

            fputcsv($handle, [
                'TOTAL', $data['totalRooms'], $data['occupiedRooms'], $data['occupancyRate'],
                $data['income'], $data['receivable'], $data['expense'], $data['profit'],
            ]);

            fputcsv($handle, []);
            fputcsv($handle, ['Mutasi']);
            fputcsv($handle, ['Tanggal', 'Properti', 'Jenis', 'Keterangan', 'Pemasukan', 'Pengeluaran']);

            foreach ($data['transactions'] as $transaction) {
                fputcsv($handle, [
                    $transaction['date'],
                    $transaction['property'],
                    $transaction['type'],
                    $transaction['description'],
                    $transaction['income'],
                    $transaction['expense'],
                ]);
            }

            fputcsv($handle, ['', '', '', 'TOTAL', $data['income'], $data['expense']]);

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    private function report(Carbon $month, int $selectedProperty, User $user): array
    {
        $properties = Property::query()
            ->visibleTo($user)
            ->when($selectedProperty, fn ($query) => $query->whereKey($selectedProperty))
            ->orderBy('name')
            ->get(['id', 'name']);

        $propertyIds = $properties->pluck('id')->map(fn ($id) => (int) $id)->all();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $roomCounts = Room::query()
            ->whereIn('property_id', $propertyIds)
            ->selectRaw('property_id, status, COUNT(*) as total')
            ->groupBy('property_id', 'status')
            ->get()
            ->groupBy('property_id');

        $incomeByProperty = $propertyIds === [] ? collect() : Invoice::query()
            ->join('contracts', 'invoices.contract_id', '=', 'contracts.id')
            ->join('rooms', 'contracts.room_id', '=', 'rooms.id')
            ->whereIn('rooms.property_id', $propertyIds)
            ->where('invoices.status', Invoice::STATUS_PAID)
            ->whereBetween('invoices.paid_at', [$start, $end])
            ->selectRaw('rooms.property_id, SUM(invoices.total_amount) as total')
            ->groupBy('rooms.property_id')
            ->pluck('total', 'property_id');

        $receivableByProperty = $propertyIds === [] ? collect() : Invoice::query()
            ->join('contracts', 'invoices.contract_id', '=', 'contracts.id')
            ->join('rooms', 'contracts.room_id', '=', 'rooms.id')
            ->whereIn('rooms.property_id', $propertyIds)
            ->whereIn('invoices.status', Invoice::PAYABLE_STATUSES)
            ->selectRaw('rooms.property_id, SUM(invoices.total_amount - invoices.amount_paid) as total')
            ->groupBy('rooms.property_id')
            ->pluck('total', 'property_id');

        $expenseByProperty = $propertyIds === [] ? collect() : Expense::query()
            ->whereIn('property_id', $propertyIds)
            ->whereBetween('expense_date', [$start, $end])
            ->selectRaw('property_id, SUM(amount) as total')
            ->groupBy('property_id')
            ->pluck('total', 'property_id');

        $summaries = $properties->map(function (Property $property) use ($roomCounts, $incomeByProperty, $receivableByProperty, $expenseByProperty) {
            $counts = ($roomCounts->get($property->id) ?? collect())->pluck('total', 'status');
            $totalRooms = (int) $counts->sum();
            $occupied = (int) ($counts[Room::STATUS_OCCUPIED] ?? 0);
            $income = (float) ($incomeByProperty[$property->id] ?? 0);
            $receivable = (float) ($receivableByProperty[$property->id] ?? 0);
            $expense = (float) ($expenseByProperty[$property->id] ?? 0);

            return [
                'property_id' => $property->id,
                'property' => $property->name,
                'total_rooms' => $totalRooms,
                'occupied_rooms' => $occupied,
                'available_rooms' => (int) ($counts[Room::STATUS_AVAILABLE] ?? 0),
                'booked_rooms' => (int) ($counts[Room::STATUS_BOOKED] ?? 0),
                'maintenance_rooms' => (int) ($counts[Room::STATUS_MAINTENANCE] ?? 0),
                'occupancy_rate' => $totalRooms > 0 ? round(($occupied / $totalRooms) * 100, 1) : 0,
                'income' => $income,
                'receivable' => $receivable,
                'expense' => $expense,
                'profit' => $income - $expense,
            ];
        })->values();

        $incomes = Invoice::query()
            ->with(['contract.user', 'contract.room.property'])
            ->where('status', Invoice::STATUS_PAID)
            ->whereBetween('paid_at', [$start, $end])
            ->when($propertyIds !== [], fn ($query) => $query->whereHas('contract.room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $propertyIds)))
            ->get()
            ->map(fn (Invoice $invoice) => [
                'date' => $invoice->paid_at->toDateString(),
                'property' => $invoice->contract->room->property->name,
                'type' => 'Pemasukan',
                'description' => 'Pembayaran '.$invoice->invoice_number.' - '.$invoice->contract->user->name,
                'income' => (float) $invoice->total_amount,
                'expense' => 0,
            ]);

        $expenses = Expense::query()
            ->with('property')
            ->whereBetween('expense_date', [$start, $end])
            ->when($propertyIds !== [], fn ($query) => $query->whereIn('property_id', $propertyIds))
            ->get()
            ->map(fn (Expense $expense) => [
                'date' => $expense->expense_date->toDateString(),
                'property' => $expense->property->name,
                'type' => 'Pengeluaran',
                'description' => $expense->category.': '.$expense->title,
                'income' => 0,
                'expense' => (float) $expense->amount,
            ]);

        $income = $summaries->sum('income');
        $expense = $summaries->sum('expense');
        $totalRooms = $summaries->sum('total_rooms');
        $occupiedRooms = $summaries->sum('occupied_rooms');

        return [
            'summaries' => $summaries,
            'transactions' => $incomes->concat($expenses)->sortByDesc('date')->values(),
            'income' => $income,
            'expense' => $expense,
            'receivable' => $summaries->sum('receivable'),
            'profit' => $income - $expense,
            'totalRooms' => $totalRooms,
            'occupiedRooms' => $occupiedRooms,
            'occupancyRate' => $totalRooms > 0 ? round(($occupiedRooms / $totalRooms) * 100, 1) : 0,
            'categories' => Expense::query()
                ->when($propertyIds !== [], fn ($query) => $query->whereIn('property_id', $propertyIds))
                ->whereBetween('expense_date', [$start, $end])
                ->selectRaw('category, SUM(amount) as total')
                ->groupBy('category')
                ->orderByDesc('total')
                ->pluck('total', 'category'),
        ];
    }
}
