<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreComplaintRequest;
use App\Models\Complaint;
use App\Models\Contract;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(): View
    {
        return view('tenant.complaints.index', [
            'complaints' => auth()->user()->complaints()
                ->with('room.property')
                ->latest()
                ->get(),
        ]);
    }

    public function create(): View
    {
        $contract = auth()->user()->contracts()
            ->where('status', Contract::STATUS_ACTIVE)
            ->with('room.property')
            ->latest('start_date')
            ->first();

        return view('tenant.complaints.create', ['contract' => $contract]);
    }

    public function store(StoreComplaintRequest $request, NotificationService $notifications): RedirectResponse
    {
        $contract = auth()->user()->contracts()
            ->where('status', Contract::STATUS_ACTIVE)
            ->latest('start_date')
            ->first();

        if (! $contract) {
            return back()->with('error', 'Anda belum memiliki kontrak aktif, sehingga komplain belum dapat dibuat.');
        }

        $complaint = auth()->user()->complaints()->create([
            'room_id' => $contract->room_id,
            'title' => $request->validated('title'),
            'description' => $request->validated('description'),
            'photo_path' => $request->file('photo')->store('complaints', 'local'),
            'status' => Complaint::STATUS_PENDING,
        ]);

        $notifications->complaintCreated($complaint);

        return redirect()->route('tenant.complaints.index')
            ->with('success', 'Laporan kerusakan berhasil dikirim. Status akan diperbarui oleh admin.');
    }
}
