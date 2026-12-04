<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $status = $request->string('contract_status')->toString();

        $tenants = User::where('role', User::ROLE_TENANT)
            ->with(['activeContract.room.property'])
            ->withCount(['contracts as active_contracts_count' => fn ($query) => $query->where('status', Contract::STATUS_ACTIVE)])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', fn ($query) => $query->whereHas('contracts', fn ($q) => $q->where('status', Contract::STATUS_ACTIVE)))
            ->when($status === 'none', fn ($query) => $query->whereDoesntHave('contracts', fn ($q) => $q->where('status', Contract::STATUS_ACTIVE)))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.tenants.index', [
            'tenants' => $tenants,
            'search' => $search,
            'contractStatus' => $status,
        ]);
    }

    public function show(User $tenant): View
    {
        $this->ensureTenant($tenant);

        $tenant->load([
            'activeContract.room.property',
            'contracts.room.property' => fn ($query) => $query->latest('start_date'),
        ]);

        return view('admin.tenants.show', [
            'tenant' => $tenant,
        ]);
    }

    public function edit(User $tenant): View
    {
        $this->ensureTenant($tenant);

        return view('admin.tenants.edit', [
            'tenant' => $tenant,
        ]);
    }

    public function update(Request $request, User $tenant): RedirectResponse
    {
        $this->ensureTenant($tenant);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($tenant->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        $tenant->name = $data['name'];
        $tenant->email = $data['email'];
        $tenant->phone = $data['phone'] ?? null;

        if (! empty($data['password'])) {
            $tenant->password = Hash::make($data['password']);
        }

        $tenant->save();

        return redirect()->route('admin.tenants.index')->with('success', 'Data penghuni berhasil diperbarui.');
    }

    public function destroy(User $tenant): RedirectResponse
    {
        $this->ensureTenant($tenant);

        if ($tenant->contracts()->exists()) {
            $hasActiveContract = $tenant->contracts()
                ->where('status', Contract::STATUS_ACTIVE)
                ->exists();

            return back()->with('error', $hasActiveContract
                ? 'Penghuni tidak dapat dihapus karena masih memiliki kontrak aktif. Akhiri kontrak terlebih dahulu.'
                : 'Penghuni tidak dapat dihapus karena memiliki riwayat kontrak dan tagihan yang harus dipertahankan untuk audit dan laporan keuangan.');
        }

        $tenant->delete();

        return redirect()->route('admin.tenants.index')->with('success', 'Penghuni berhasil dihapus.');
    }

    private function ensureTenant(User $tenant): void
    {
        abort_unless($tenant->role === User::ROLE_TENANT, 404);
    }
}
