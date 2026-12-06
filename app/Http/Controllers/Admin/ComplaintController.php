<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateComplaintRequest;
use App\Models\Complaint;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString();

        $complaints = Complaint::with('user', 'room.property')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('room', function ($roomQuery) use ($search) {
                            $roomQuery->where('room_number', 'like', "%{$search}%")
                                ->orWhereHas('property', fn ($propertyQuery) => $propertyQuery->where('name', 'like', "%{$search}%"));
                        });
                });
            })
            ->when(in_array($status, Complaint::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.complaints.index', [
            'complaints' => $complaints,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function edit(Complaint $complaint): View
    {
        return view('admin.complaints.edit', [
            'complaint' => $complaint->load('user', 'room.property', 'comments.user'),
            'statuses' => Complaint::STATUSES,
        ]);
    }

    public function update(UpdateComplaintRequest $request, Complaint $complaint, NotificationService $notifications): RedirectResponse
    {
        $complaint->update($request->validated());

        $statusChanged = $complaint->wasChanged('status');
        $replyChanged = $complaint->wasChanged('admin_reply') && filled($complaint->admin_reply);

        if ($statusChanged || $replyChanged) {
            $notifications->complaintReplied($complaint);
        }

        return redirect()->route('admin.complaints.index')
            ->with('success', 'Status komplain berhasil diperbarui.');
    }

    public function comment(Request $request, Complaint $complaint, NotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $comment = $complaint->comments()->create([
            'user_id' => auth()->id(),
            'body' => trim($data['body']),
        ]);

        $notifications->complaintCommentAdded($complaint, $comment);

        return back()->with('success', 'Komentar berhasil dikirim.');
    }
}
