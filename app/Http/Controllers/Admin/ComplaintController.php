<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateComplaintRequest;
use App\Models\Complaint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();

        $query = Complaint::with('user', 'room.property');

        if (in_array($status, Complaint::STATUSES, true)) {
            $query->where('status', $status);
        }

        return view('admin.complaints.index', [
            'complaints' => $query->latest()->get(),
            'status' => $status,
        ]);
    }

    public function edit(Complaint $complaint): View
    {
        return view('admin.complaints.edit', [
            'complaint' => $complaint->load('user', 'room.property'),
            'statuses' => Complaint::STATUSES,
        ]);
    }

    public function update(UpdateComplaintRequest $request, Complaint $complaint): RedirectResponse
    {
        $complaint->update($request->validated());

        return redirect()->route('admin.complaints.index')
            ->with('success', 'Status komplain berhasil diperbarui.');
    }
}
