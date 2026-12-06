<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingStatusNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENT_CREATED = 'created';

    public const EVENT_APPROVED = 'approved';

    public const EVENT_REJECTED = 'rejected';

    public const EVENT_CANCELLED = 'cancelled';

    public const EVENT_EXPIRED = 'expired';

    public int $tries = 3;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly Booking $booking,
        public readonly string $event,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking->loadMissing('room.property');
        $room = $booking->room;
        $expiresAt = $booking->expires_at?->translatedFormat('d M Y H:i');

        $subject = match ($this->event) {
            self::EVENT_APPROVED => 'Booking Anda disetujui',
            self::EVENT_REJECTED => 'Booking Anda ditolak',
            self::EVENT_CANCELLED => 'Booking Anda dibatalkan',
            self::EVENT_EXPIRED => 'Booking Anda kedaluwarsa',
            default => 'Pengajuan booking diterima',
        };

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting('Halo '.$booking->name.',')
            ->line(match ($this->event) {
                self::EVENT_APPROVED => 'Kabar baik! Pengajuan booking Anda telah disetujui admin.',
                self::EVENT_REJECTED => 'Mohon maaf, pengajuan booking Anda belum dapat kami setujui.',
                self::EVENT_CANCELLED => 'Booking Anda telah dibatalkan.',
                self::EVENT_EXPIRED => 'Booking Anda dibatalkan otomatis karena melewati batas waktu konfirmasi.',
                default => 'Terima kasih, pengajuan booking Anda sudah kami terima.',
            })
            ->line('Kode booking: '.$booking->reference)
            ->line('Kamar: '.$room->room_number.' — '.$room->property->name)
            ->line('Rencana masuk: '.$booking->move_in_date->translatedFormat('d F Y'))
            ->line('Durasi sewa: '.$booking->duration_months.' bulan')
            ->line('Status: '.$booking->statusLabel());

        if ($booking->admin_note) {
            $mail->line('Catatan admin: '.$booking->admin_note);
        }

        if ($this->event === self::EVENT_CREATED && $expiresAt) {
            $mail->line('Silakan tunggu konfirmasi admin sebelum '.$expiresAt.'.');
        } elseif ($this->event === self::EVENT_APPROVED && $expiresAt) {
            $mail->line('Konfirmasi kontrak sebelum '.$expiresAt.' agar kamar tetap Anda tahan.');
        } elseif ($this->event === self::EVENT_APPROVED) {
            $mail->line('Silakan hubungi admin untuk menyelesaikan kontrak.');
        }

        return $mail
            ->action('Cek Status Booking', route('bookings.status', ['reference' => $booking->reference]))
            ->line('Simpan kode booking ini untuk memeriksa status atau membatalkan pengajuan.')
            ->salutation('Salam, '.config('app.name'));
    }
}
