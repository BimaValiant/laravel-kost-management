<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreExpenseRequest;
use App\Http\Requests\Admin\UpdateExpenseRequest;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Property;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $month = parse_month($request->string('month')->toString());
        $search = trim((string) $request->string('search'));
        $selectedProperty = $request->integer('property_id');

        $query = Expense::with('property')
            ->whereBetween('expense_date', [
                $month->copy()->startOfMonth(),
                $month->copy()->endOfMonth(),
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('title', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhereHas('property', fn ($propertyQuery) => $propertyQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($selectedProperty, fn ($query) => $query->where('property_id', $selectedProperty));

        $total = (clone $query)->sum('amount');

        $expenses = $query
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.expenses.index', [
            'expenses' => $expenses,
            'properties' => Property::orderBy('name')->get(),
            'month' => $month->format('Y-m'),
            'search' => $search,
            'selectedProperty' => $selectedProperty,
            'total' => $total,
            'totalLabel' => ($search !== '' || $selectedProperty) ? 'Total hasil filter' : 'Total bulan ini',
        ]);
    }

    public function create(): View
    {
        return view('admin.expenses.create', [
            'properties' => Property::orderBy('name')->get(),
        ]);
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $expense = Expense::create($request->validated());

        AuditLogger::record(
            AuditLog::EVENT_EXPENSE_CREATED,
            $expense,
            "Pengeluaran {$expense->title} dicatat.",
            [],
            $this->expenseSnapshot($expense),
        );

        return redirect()->route('admin.expenses.index')
            ->with('success', 'Pengeluaran berhasil dicatat.');
    }

    public function edit(Expense $expense): View
    {
        return view('admin.expenses.edit', [
            'expense' => $expense,
            'properties' => Property::orderBy('name')->get(),
        ]);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $before = $this->expenseSnapshot($expense);

        $expense->update($request->validated());

        $changes = AuditLogger::diff($before, $this->expenseSnapshot($expense->fresh()));

        if ($changes['new'] !== []) {
            AuditLogger::record(
                AuditLog::EVENT_EXPENSE_UPDATED,
                $expense,
                "Pengeluaran {$expense->title} diperbarui.",
                $changes['old'],
                $changes['new'],
            );
        }

        return redirect()->route('admin.expenses.index')
            ->with('success', 'Pengeluaran berhasil diperbarui.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $snapshot = $this->expenseSnapshot($expense);
        $title = $expense->title;

        $expense->delete();

        AuditLogger::record(
            AuditLog::EVENT_EXPENSE_DELETED,
            $expense,
            "Pengeluaran {$title} dihapus.",
            $snapshot,
        );

        return back()->with('success', 'Pengeluaran berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function expenseSnapshot(Expense $expense): array
    {
        return AuditLogger::snapshot($expense, [
            'property_id',
            'title',
            'amount',
            'expense_date',
            'category',
        ]);
    }
}
