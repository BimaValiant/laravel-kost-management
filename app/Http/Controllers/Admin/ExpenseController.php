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
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $month = parse_month($request->string('month')->toString());
        $search = trim((string) $request->string('search'));
        $selectedProperty = $request->integer('property_id');
        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        $query = Expense::with('property')
            ->when($visiblePropertyIds !== null, fn ($query) => $query->whereIn('property_id', $visiblePropertyIds))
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
            'properties' => Property::query()->visibleTo($request->user())->orderBy('name')->get(),
            'month' => $month->format('Y-m'),
            'search' => $search,
            'selectedProperty' => $selectedProperty,
            'total' => $total,
            'totalLabel' => ($search !== '' || $selectedProperty) ? 'Total hasil filter' : 'Total bulan ini',
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.expenses.create', [
            'properties' => Property::query()->visibleTo($request->user())->orderBy('name')->get(),
        ]);
    }

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        $data = $request->validated();

        abort_unless($request->user()->canAccessProperty((int) $data['property_id']), 403);

        $receipt = $request->file('receipt');
        unset($data['receipt']);

        if ($receipt) {
            $data['receipt_path'] = $receipt->store('expenses', 'local');
        }

        $expense = Expense::create($data);

        AuditLogger::record(
            AuditLog::EVENT_EXPENSE_CREATED,
            $expense,
            "Pengeluaran {$expense->title} dicatat.",
            [],
            $this->expenseSnapshot($expense),
        );

        if ($receipt) {
            AuditLogger::record(
                AuditLog::EVENT_EXPENSE_RECEIPT_UPLOADED,
                $expense,
                "Bukti pengeluaran {$expense->title} diunggah.",
                [],
                ['receipt_path' => $expense->receipt_path],
            );
        }

        return redirect()->route('admin.expenses.index')
            ->with('success', 'Pengeluaran berhasil dicatat.');
    }

    public function edit(Request $request, Expense $expense): View
    {
        abort_unless($request->user()->canAccessProperty($expense->property_id), 403);

        return view('admin.expenses.edit', [
            'expense' => $expense,
            'properties' => Property::query()->visibleTo($request->user())->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense): RedirectResponse
    {
        abort_unless($request->user()->canAccessProperty($expense->property_id), 403);
        abort_unless($request->user()->canAccessProperty((int) $request->validated('property_id')), 403);

        $before = $this->expenseSnapshot($expense);
        $data = $request->validated();
        $receipt = $request->file('receipt');
        $removeReceipt = $request->boolean('remove_receipt');
        unset($data['receipt'], $data['remove_receipt']);

        if ($receipt || $removeReceipt) {
            if ($expense->receipt_path) {
                Storage::disk('local')->delete($expense->receipt_path);
            }

            $data['receipt_path'] = $receipt?->store('expenses', 'local');
        }

        $expense->update($data);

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

        if ($receipt) {
            AuditLogger::record(
                AuditLog::EVENT_EXPENSE_RECEIPT_UPLOADED,
                $expense,
                "Bukti pengeluaran {$expense->title} diperbarui.",
                [],
                ['receipt_path' => $expense->receipt_path],
            );
        }

        return redirect()->route('admin.expenses.index')
            ->with('success', 'Pengeluaran berhasil diperbarui.');
    }

    public function destroy(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless($request->user()->canAccessProperty($expense->property_id), 403);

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
            'receipt_path',
        ]);
    }
}
