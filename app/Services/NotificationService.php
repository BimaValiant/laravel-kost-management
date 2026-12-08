<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\ComplaintComment;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\TenantRequest;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\BookingStatusNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class NotificationService
{
    public function __construct(private ?WhatsAppService $whatsapp = null)
    {
        $this->whatsapp ??= app(WhatsAppService::class);
    }

    public function invoiceCreated(Invoice $invoice): void
    {
        $invoice->loadMissing('contract.user');
        $tenant = $invoice->contract->user;

        $this->send($tenant, new AppNotification(
            title: 'Tagihan baru terbit',
            message: sprintf(
                'Tagihan %s untuk %s sebesar %s telah terbit. Jatuh tempo %s.',
                $invoice->invoice_number,
                $invoice->billing_month->translatedFormat('F Y'),
                rupiah($invoice->total_amount),
                $invoice->due_date->format('d M Y'),
            ),
            url: route('tenant.invoices.index'),
            icon: 'receipt',
            tone: 'info',
            meta: ['kind' => 'invoice.created', 'invoice_id' => $invoice->id],
            mail: true,
            mailSubject: 'Tagihan baru '.$invoice->invoice_number,
        ));
    }

    public function invoiceReminder(Invoice $invoice): void
    {
        $invoice->loadMissing('contract.user');
        $tenant = $invoice->contract->user;

        if ($this->alreadyNotified($tenant, 'invoice.reminder', 'invoice_id', $invoice->id)) {
            return;
        }

        $this->send($tenant, new AppNotification(
            title: 'Pengingat jatuh tempo',
            message: sprintf(
                'Tagihan %s sebesar %s akan jatuh tempo pada %s. Segera lakukan pembayaran.',
                $invoice->invoice_number,
                rupiah($invoice->isPartial() ? $invoice->remainingAmount() : $invoice->total_amount),
                $invoice->due_date->format('d M Y'),
            ),
            url: route('tenant.invoices.index'),
            icon: 'clock',
            tone: 'warning',
            meta: ['kind' => 'invoice.reminder', 'invoice_id' => $invoice->id],
            mail: true,
            mailSubject: 'Pengingat jatuh tempo '.$invoice->invoice_number,
        ));
    }

    public function invoiceOverdue(Invoice $invoice): void
    {
        $invoice->loadMissing('contract.user');
        $tenant = $invoice->contract->user;

        if ($this->alreadyNotified($tenant, 'invoice.overdue', 'invoice_id', $invoice->id)) {
            return;
        }

        $this->send($tenant, new AppNotification(
            title: 'Tagihan sudah jatuh tempo',
            message: sprintf(
                'Tagihan %s sebesar %s telah melewati jatuh tempo %s. Mohon segera diselesaikan.',
                $invoice->invoice_number,
                rupiah($invoice->isPartial() ? $invoice->remainingAmount() : $invoice->total_amount),
                $invoice->due_date->format('d M Y'),
            ),
            url: route('tenant.invoices.index'),
            icon: 'receipt',
            tone: 'danger',
            meta: ['kind' => 'invoice.overdue', 'invoice_id' => $invoice->id],
            mail: true,
            mailSubject: 'Tagihan jatuh tempo '.$invoice->invoice_number,
        ));
    }

    public function invoicePaid(Invoice $invoice, bool $notifyAdmins = false): void
    {
        $invoice->loadMissing('contract.user');
        $tenant = $invoice->contract->user;

        $this->send($tenant, new AppNotification(
            title: 'Pembayaran berhasil',
            message: sprintf(
                'Pembayaran tagihan %s sebesar %s sudah kami terima. Status tagihan: LUNAS.',
                $invoice->invoice_number,
                rupiah($invoice->total_amount),
            ),
            url: route('tenant.invoices.index'),
            icon: 'check-circle',
            tone: 'success',
            meta: ['kind' => 'invoice.paid', 'invoice_id' => $invoice->id],
            mail: true,
            mailSubject: 'Pembayaran diterima '.$invoice->invoice_number,
        ));

        if (! $notifyAdmins) {
            return;
        }

        $this->notifyAdmins(new AppNotification(
            title: 'Pembayaran Midtrans diterima',
            message: sprintf(
                '%s membayar tagihan %s sebesar %s.',
                $tenant->name,
                $invoice->invoice_number,
                rupiah($invoice->total_amount),
            ),
            url: route('admin.invoices.history', $invoice),
            icon: 'wallet',
            tone: 'success',
            meta: ['kind' => 'invoice.paid', 'invoice_id' => $invoice->id],
        ));
    }

    public function invoicePaymentReversed(Invoice $invoice, string $transactionStatus, float $refundAmount): void
    {
        $invoice->loadMissing('contract.user');
        $tenant = $invoice->contract->user;
        $isChargeback = str_contains($transactionStatus, 'chargeback');
        $isPartial = str_contains($transactionStatus, 'partial');
        $label = $isChargeback ? 'chargeback' : 'refund';

        $this->send($tenant, new AppNotification(
            title: $isChargeback ? 'Pembayaran dibatalkan (chargeback)' : 'Pembayaran direfund',
            message: sprintf(
                '%s sebesar %s untuk tagihan %s telah diproses. Tagihan ini tidak lagi berstatus lunas.',
                $isPartial ? 'Sebagian pembayaran' : 'Pembayaran',
                rupiah($refundAmount),
                $invoice->invoice_number,
            ),
            url: route('tenant.invoices.index'),
            icon: 'receipt',
            tone: 'warning',
            meta: ['kind' => 'invoice.payment_reversed', 'invoice_id' => $invoice->id, 'transaction_status' => $transactionStatus],
        ));

        $this->notifyAdmins(new AppNotification(
            title: $isChargeback ? 'Chargeback Midtrans diterima' : 'Refund Midtrans diproses',
            message: sprintf(
                '%s: tagihan %s sebesar %s ditandai %s. Status tagihan dikembalikan ke belum lunas.',
                $tenant?->name ?? 'Penghuni',
                $invoice->invoice_number,
                rupiah($refundAmount),
                $label,
            ),
            url: route('admin.invoices.history', $invoice),
            icon: 'receipt',
            tone: 'danger',
            meta: ['kind' => 'invoice.payment_reversed', 'invoice_id' => $invoice->id, 'transaction_status' => $transactionStatus],
        ));
    }

    /**
     * Kabari penghuni ketika tagihan otomatis disesuaikan/di-void karena
     * perpindahan kamar atau kontrak berakhir.
     *
     * @param  array<int, array{invoice_number: string, billing_month: string, action: 'adjusted'|'voided', old_total: float, new_total: float, reason: string}>  $changes
     */
    public function contractInvoicesChanged(Contract $contract, string $context, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        $contract->loadMissing('user');
        $tenant = $contract->user;

        if (! $tenant) {
            return;
        }

        $lines = array_map(function (array $change): string {
            if ($change['action'] === 'voided') {
                return sprintf(
                    'Tagihan %s (%s) dibatalkan.',
                    $change['invoice_number'],
                    $change['billing_month'],
                );
            }

            return sprintf(
                'Tagihan %s (%s) disesuaikan dari %s menjadi %s.',
                $change['invoice_number'],
                $change['billing_month'],
                rupiah($change['old_total']),
                rupiah($change['new_total']),
            );
        }, $changes);

        $this->send($tenant, new AppNotification(
            title: 'Tagihan disesuaikan',
            message: sprintf(
                'Tagihan Anda disesuaikan karena %s. %s',
                $context,
                implode(' ', $lines),
            ),
            url: route('tenant.invoices.index'),
            icon: 'receipt',
            tone: 'warning',
            meta: [
                'kind' => 'invoice.adjusted',
                'contract_id' => $contract->id,
                'context' => $context,
                'changes' => $changes,
            ],
            mail: true,
            mailSubject: 'Penyesuaian tagihan kontrak #'.$contract->id,
        ));
    }

    public function complaintReplied(Complaint $complaint): void
    {
        $complaint->loadMissing('user', 'room');
        $tenant = $complaint->user;
        $reply = trim((string) $complaint->admin_reply);

        $message = $reply !== ''
            ? sprintf(
                'Admin menanggapi komplain "%s": %s',
                $complaint->title,
                Str::limit($reply, 160),
            )
            : sprintf(
                'Status komplain "%s" diperbarui menjadi %s.',
                $complaint->title,
                Str::headline($complaint->status),
            );

        $this->send($tenant, new AppNotification(
            title: 'Komplain ditanggapi',
            message: $message,
            url: route('tenant.complaints.index'),
            icon: 'message',
            tone: $complaint->isResolved() ? 'success' : 'info',
            meta: ['kind' => 'complaint.replied', 'complaint_id' => $complaint->id],
            mail: true,
        ));
    }

    public function complaintCreated(Complaint $complaint): void
    {
        $complaint->loadMissing('user', 'room');

        $this->notifyAdmins(new AppNotification(
            title: 'Komplain baru masuk',
            message: sprintf(
                '%s melaporkan "%s" untuk kamar %s.',
                $complaint->user->name,
                $complaint->title,
                $complaint->room->room_number,
            ),
            url: route('admin.complaints.edit', $complaint),
            icon: 'message',
            tone: 'warning',
            meta: ['kind' => 'complaint.created', 'complaint_id' => $complaint->id],
        ));
    }

    public function complaintCommentAdded(Complaint $complaint, ComplaintComment $comment): void
    {
        $complaint->loadMissing('user', 'room');
        $comment->loadMissing('user');

        $fromAdmin = $comment->user?->isAdmin() ?? false;

        $notification = new AppNotification(
            title: $fromAdmin ? 'Tanggapan baru pada komplain' : 'Komentar baru pada komplain',
            message: sprintf(
                '%s • "%s": %s',
                $comment->user?->name ?? 'Pengguna',
                $complaint->title,
                Str::limit($comment->body, 160),
            ),
            url: $fromAdmin
                ? route('tenant.complaints.index')
                : route('admin.complaints.edit', $complaint),
            icon: 'message',
            tone: $fromAdmin ? 'info' : 'warning',
            meta: [
                'kind' => 'complaint.comment',
                'complaint_id' => $complaint->id,
                'comment_id' => $comment->id,
            ],
        );

        if ($fromAdmin) {
            $this->send($complaint->user, $notification);

            return;
        }

        $this->notifyAdmins($notification);
    }

    public function tenantRequestCreated(TenantRequest $tenantRequest): void
    {
        $tenantRequest->loadMissing('user', 'contract.room.property', 'preferredRoom.property');

        $detail = $tenantRequest->isExtension()
            ? 'perpanjangan '.$tenantRequest->duration_months.' bulan'
            : 'pindah ke kamar '.($tenantRequest->preferredRoom?->room_number ?? '-');

        $this->notifyAdmins(new AppNotification(
            title: 'Permintaan penghuni baru',
            message: sprintf(
                '%s mengajukan %s untuk kamar %s (%s).',
                $tenantRequest->user->name,
                $detail,
                $tenantRequest->contract?->room?->room_number ?? '-',
                $tenantRequest->contract?->room?->property?->name ?? '-',
            ),
            url: route('admin.requests.index'),
            icon: 'file',
            tone: 'info',
            meta: ['kind' => 'tenant_request.created', 'tenant_request_id' => $tenantRequest->id],
        ));
    }

    public function tenantRequestUpdated(TenantRequest $tenantRequest): void
    {
        $tenantRequest->loadMissing('user', 'contract.room', 'newContract.room.property');

        $approved = $tenantRequest->status === TenantRequest::STATUS_APPROVED;
        $note = filled($tenantRequest->admin_note)
            ? ' Catatan admin: '.Str::limit($tenantRequest->admin_note, 140)
            : '';

        if ($approved && $tenantRequest->newContract) {
            $newContract = $tenantRequest->newContract;

            $title = 'Pindah kamar disetujui';
            $message = sprintf(
                'Permintaan pindah kamar Anda telah disetujui. Kontrak baru #%d aktif untuk kamar %s (%s) mulai %s hingga %s.%s',
                $newContract->id,
                $newContract->room?->room_number ?? '-',
                $newContract->room?->property?->name ?? '-',
                $newContract->start_date->translatedFormat('d M Y'),
                $newContract->end_date->translatedFormat('d M Y'),
                $note,
            );
        } else {
            $title = $approved ? 'Permintaan disetujui' : 'Permintaan ditolak';
            $message = sprintf(
                'Permintaan %s Anda %s.%s',
                strtolower($tenantRequest->typeLabel()),
                $approved ? 'telah disetujui' : 'belum dapat disetujui',
                $note,
            );
        }

        $this->send($tenantRequest->user, new AppNotification(
            title: $title,
            message: $message,
            url: route('tenant.contracts.index'),
            icon: $approved ? 'check-circle' : 'message',
            tone: $approved ? 'success' : 'warning',
            meta: ['kind' => 'tenant_request.updated', 'tenant_request_id' => $tenantRequest->id],
            mail: true,
        ));
    }

    public function bookingCreated(Booking $booking): void
    {
        $booking->loadMissing('room.property');

        $this->notifyAdmins(new AppNotification(
            title: 'Pengajuan booking baru',
            message: sprintf(
                '%s mengajukan booking kamar %s (%s) untuk %d bulan mulai %s.',
                $booking->name,
                $booking->room->room_number,
                $booking->room->property->name,
                $booking->duration_months,
                $booking->move_in_date->translatedFormat('d M Y'),
            ),
            url: route('admin.bookings.index'),
            icon: 'receipt',
            tone: 'info',
            meta: ['kind' => 'booking.created', 'booking_id' => $booking->id],
        ));

        $this->notifyBookingApplicant($booking, BookingStatusNotification::EVENT_CREATED);
    }

    public function bookingApproved(Booking $booking): void
    {
        $this->notifyBookingApplicant($booking, BookingStatusNotification::EVENT_APPROVED);
    }

    public function bookingRejected(Booking $booking): void
    {
        $this->notifyBookingApplicant($booking, BookingStatusNotification::EVENT_REJECTED);
    }

    public function bookingCancelled(Booking $booking): void
    {
        $this->notifyBookingApplicant($booking, BookingStatusNotification::EVENT_CANCELLED);
    }

    public function bookingExpired(Booking $booking): void
    {
        $booking->loadMissing('room.property');

        $this->notifyAdmins(new AppNotification(
            title: 'Booking kedaluwarsa otomatis',
            message: sprintf(
                'Booking %s untuk kamar %s (%s) dibatalkan otomatis setelah melewati batas waktu. Kamar kembali tersedia.',
                $booking->name,
                $booking->room->room_number,
                $booking->room->property->name,
            ),
            url: route('admin.bookings.index'),
            icon: 'clock',
            tone: 'warning',
            meta: ['kind' => 'booking.expired', 'booking_id' => $booking->id],
        ));

        $this->notifyBookingApplicant($booking, BookingStatusNotification::EVENT_EXPIRED);
    }

    private function notifyBookingApplicant(Booking $booking, string $event): void
    {
        $booking->loadMissing('room.property');

        if (filled($booking->email)) {
            Notification::route('mail', $booking->email)
                ->notify(new BookingStatusNotification($booking, $event));
        }

        $this->whatsapp->notifyBookingStatus($booking, $event);
    }

    public function contractExpiring(Contract $contract, int $days): bool
    {
        $contract->loadMissing('user', 'room');
        $tenant = $contract->user;
        $tone = $days <= 7 ? 'danger' : 'warning';
        $endDateFormatted = $contract->end_date->translatedFormat('d M Y');
        $meta = ['kind' => 'contract.expiring', 'contract_id' => $contract->id, 'days' => $days];
        $tenantNotified = false;

        if ($tenant && ! $this->alreadyNotified($tenant, 'contract.expiring', 'contract_id', $contract->id, ['days' => $days])) {
            $this->send($tenant, new AppNotification(
                title: "Kontrak akan berakhir (H-{$days})",
                message: sprintf(
                    'Kontrak kamar %s akan berakhir pada %s (%d hari lagi). Hubungi admin jika ingin memperpanjang sewa.',
                    $contract->room->room_number,
                    $endDateFormatted,
                    $days,
                ),
                url: route('tenant.dashboard'),
                icon: 'clock',
                tone: $tone,
                meta: $meta,
            ));
            $tenantNotified = true;
        }

        $this->notifyAdminsOnce(
            'contract.expiring',
            'contract_id',
            $contract->id,
            fn () => new AppNotification(
                title: "Kontrak akan berakhir (H-{$days})",
                message: sprintf(
                    'Kontrak #%d (%s, kamar %s) akan berakhir pada %s.',
                    $contract->id,
                    $tenant?->name ?? 'Penghuni',
                    $contract->room->room_number,
                    $endDateFormatted,
                ),
                url: route('admin.contracts.edit', $contract),
                icon: 'clock',
                tone: $tone,
                meta: $meta,
            ),
            ['days' => $days],
        );

        return $tenantNotified;
    }

    public function contractExpired(Contract $contract): void
    {
        $contract->loadMissing('user', 'room');
        $tenant = $contract->user;
        $endDateFormatted = $contract->end_date->translatedFormat('d M Y');
        $meta = ['kind' => 'contract.expired', 'contract_id' => $contract->id];

        if ($tenant && ! $this->alreadyNotified($tenant, 'contract.expired', 'contract_id', $contract->id)) {
            $this->send($tenant, new AppNotification(
                title: 'Kontrak telah berakhir',
                message: sprintf(
                    'Kontrak kamar %s telah berakhir otomatis pada %s.',
                    $contract->room->room_number,
                    $endDateFormatted,
                ),
                url: route('tenant.dashboard'),
                icon: 'clock',
                tone: 'info',
                meta: $meta,
            ));
        }

        $this->notifyAdminsOnce(
            'contract.expired',
            'contract_id',
            $contract->id,
            fn () => new AppNotification(
                title: 'Kontrak berakhir otomatis',
                message: sprintf(
                    'Kontrak #%d (%s, kamar %s) berakhir otomatis per %s. Kamar kini tersedia.',
                    $contract->id,
                    $tenant?->name ?? 'Penghuni',
                    $contract->room->room_number,
                    $endDateFormatted,
                ),
                url: route('admin.contracts.edit', $contract),
                icon: 'clock',
                tone: 'warning',
                meta: $meta,
            ),
        );
    }

    private function send(?User $user, AppNotification $notification): void
    {
        $user?->notify($notification);
    }

    private function notifyAdmins(AppNotification $notification): void
    {
        User::query()
            ->where('role', User::ROLE_ADMIN)
            ->get()
            ->each(fn (User $admin) => $admin->notify($notification));
    }

    /**
     * @param  callable(): AppNotification  $makeNotification
     * @param  array<string, mixed>  $extraMeta
     */
    private function notifyAdminsOnce(
        string $kind,
        string $subjectKey,
        int $subjectId,
        callable $makeNotification,
        array $extraMeta = [],
    ): void {
        User::query()
            ->where('role', User::ROLE_ADMIN)
            ->get()
            ->each(function (User $admin) use ($kind, $subjectKey, $subjectId, $makeNotification, $extraMeta) {
                if (! $this->alreadyNotified($admin, $kind, $subjectKey, $subjectId, $extraMeta)) {
                    $admin->notify($makeNotification());
                }
            });
    }

    /**
     * @param  array<string, mixed>  $extraMeta
     */
    private function alreadyNotified(
        User $user,
        string $kind,
        string $subjectKey,
        int $subjectId,
        array $extraMeta = [],
    ): bool {
        $query = $user->notifications()
            ->where('data->kind', $kind)
            ->where("data->{$subjectKey}", $subjectId)
            ->whereDate('created_at', now()->toDateString());

        foreach ($extraMeta as $key => $value) {
            $query->where("data->{$key}", $value);
        }

        return $query->exists();
    }
}
