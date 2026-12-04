<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;

class NotificationService
{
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
                rupiah($invoice->total_amount),
                $invoice->due_date->format('d M Y'),
            ),
            url: route('tenant.invoices.index'),
            icon: 'clock',
            tone: 'warning',
            meta: ['kind' => 'invoice.reminder', 'invoice_id' => $invoice->id],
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
                rupiah($invoice->total_amount),
                $invoice->due_date->format('d M Y'),
            ),
            url: route('tenant.invoices.index'),
            icon: 'receipt',
            tone: 'danger',
            meta: ['kind' => 'invoice.overdue', 'invoice_id' => $invoice->id],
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
