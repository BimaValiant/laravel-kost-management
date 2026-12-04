<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreExpenseRequest;
use App\Http\Requests\Admin\UpdateExpenseRequest;
use App\Models\Expense;
use App\Models\Property;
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
        Expense::create($request->validated());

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
        $expense->update($request->validated());

        return redirect()->route('admin.expenses.index')
            ->with('success', 'Pengeluaran berhasil diperbarui.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $expense->delete();

        return back()->with('success', 'Pengeluaran berhasil dihapus.');
    }
}
