<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $month = parse_month($request->string('month')->toString());

        return view('admin.reports.index', array_merge($this->cashFlow($month), [
            'month' => $month->format('Y-m'),
        ]));
    }

    public function export(Request $request): StreamedResponse
    {
        $month = parse_month($request->string('month')->toString());
        $data = $this->cashFlow($month);
        $filename = 'arus-kas-'.$month->format('Y-m').'.csv';

        return response()->streamDownload(function () use ($data) {
            echo "\xEF\xBB\xBF"; // BOM agar Excel membaca UTF-8 dengan benar.

            $handle = fopen('php://output', 'w');

            fputcsv($handle, ['Tanggal', 'Jenis', 'Keterangan', 'Pemasukan', 'Pengeluaran']);

            foreach ($data['transactions'] as $transaction) {
                fputcsv($handle, [
                    $transaction['date'],
                    $transaction['type'],
                    $transaction['description'],
                    $transaction['income'],
                    $transaction['expense'],
                ]);
            }

            fputcsv($handle, ['', '', 'TOTAL', $data['income'], $data['expense']]);

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    private function cashFlow(Carbon $month): array
    {
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        $incomes = Invoice::where('status', Invoice::STATUS_PAID)
            ->whereBetween('paid_at', [$start, $end])
            ->with('contract.user')
            ->get()
            ->map(fn (Invoice $invoice) => [
                'date' => $invoice->paid_at->toDateString(),
                'type' => 'Pemasukan',
                'description' => 'Pembayaran '.$invoice->invoice_number.' - '.$invoice->contract->user->name,
                'income' => (float) $invoice->total_amount,
                'expense' => 0,
            ]);

        $expenses = Expense::whereBetween('expense_date', [$start, $end])
            ->get()
            ->map(fn (Expense $expense) => [
                'date' => $expense->expense_date->toDateString(),
                'type' => 'Pengeluaran',
                'description' => $expense->category.': '.$expense->title,
                'income' => 0,
                'expense' => (float) $expense->amount,
            ]);

        return [
            'transactions' => $incomes->concat($expenses)->sortByDesc('date')->values(),
            'income' => $incomes->sum('income'),
            'expense' => $expenses->sum('expense'),
            'categories' => Expense::whereBetween('expense_date', [$start, $end])
                ->selectRaw('category, SUM(amount) as total')
                ->groupBy('category')
                ->orderByDesc('total')
                ->pluck('total', 'category'),
        ];
    }
}
