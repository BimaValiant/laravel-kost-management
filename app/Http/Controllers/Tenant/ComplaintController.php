<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreComplaintRequest;
use App\Models\AuditLog;
use App\Models\Complaint;
use App\Models\Contract;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComplaintController extends Controller
{
    public function index(): View
    {
        return view('tenant.complaints.index', [
            'complaints' => auth()->user()->complaints()
                ->with('room.property', 'comments.user')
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

        AuditLogger::record(
            AuditLog::EVENT_COMPLAINT_CREATED,
            $complaint,
            "Komplain \"{$complaint->title}\" dibuat.",
            [],
            [
                'room_id' => $complaint->room_id,
                'title' => $complaint->title,
                'photo_path' => $complaint->photo_path,
            ],
        );

        $notifications->complaintCreated($complaint);

        return redirect()->route('tenant.complaints.index')
            ->with('success', 'Laporan kerusakan berhasil dikirim. Status akan diperbarui oleh admin.');
    }

    public function comment(Request $request, Complaint $complaint, NotificationService $notifications): RedirectResponse
    {
        abort_unless($complaint->user_id === auth()->id(), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $comment = $complaint->comments()->create([
            'user_id' => auth()->id(),
            'body' => trim($data['body']),
        ]);

        AuditLogger::record(
            AuditLog::EVENT_COMPLAINT_COMMENT_ADDED,
            $complaint,
            "Komentar ditambahkan pada komplain \"{$complaint->title}\".",
            [],
            ['comment_id' => $comment->id, 'body' => $comment->body],
        );

        $notifications->complaintCommentAdded($complaint, $comment);

        return back()->with('success', 'Komentar berhasil dikirim.');
    }
}
