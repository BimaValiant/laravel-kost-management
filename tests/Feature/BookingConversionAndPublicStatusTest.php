<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppMessage;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Contract;
use App\Models\Room;
use App\Models\User;
use App\Notifications\BookingStatusNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookingConversionAndPublicStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function createBooking(array $overrides = []): Booking
    {
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $payload = array_merge([
            'room_id' => $room->id,
            'name' => 'Calon Penghuni',
            'email' => 'calon@example.com',
            'phone' => '081234567890',
            'move_in_date' => now()->addDays(3)->toDateString(),
            'duration_months' => 6,
        ], $overrides);

        $this->post(route('bookings.store'), $payload)->assertRedirect(route('home'));

        return Booking::where('email', $payload['email'])->latest('id')->firstOrFail();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@kost.test')->firstOrFail();
    }

    public function test_public_status_page_looks_up_a_booking_by_reference(): void
    {
        $booking = $this->createBooking();

        $this->assertNotNull($booking->reference);
        $this->assertStringStartsWith('BK-', $booking->reference);

        $this->get(route('bookings.status', ['reference' => $booking->reference]))
            ->assertOk()
            ->assertSee($booking->reference)
            ->assertSee('Menunggu konfirmasi')
            ->assertSee('Batalkan Booking');

        $this->get(route('bookings.status', ['reference' => 'BK-TIDAKADA']))
            ->assertOk()
            ->assertSee('Kode booking tidak ditemukan');
    }

    public function test_prospective_tenant_can_cancel_their_booking_from_the_public_page(): void
    {
        $booking = $this->createBooking();
        $room = $booking->room;

        $this->post(route('bookings.cancel'), [
            'reference' => $booking->reference,
            'email' => $booking->email,
        ])
            ->assertRedirect(route('bookings.status', ['reference' => $booking->reference]))
            ->assertSessionHas('success');

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_AVAILABLE, $room->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'event' => AuditLog::EVENT_BOOKING_CANCELLED,
            'auditable_type' => Booking::class,
            'auditable_id' => $booking->id,
            'user_id' => null,
        ]);

        // A cancelled booking can never be cancelled again.
        $this->post(route('bookings.cancel'), [
            'reference' => $booking->reference,
            'email' => $booking->email,
        ])->assertSessionHas('error');
    }

    public function test_public_cancel_requires_the_matching_email(): void
    {
        $booking = $this->createBooking();
        $room = $booking->room;

        $this->post(route('bookings.cancel'), [
            'reference' => $booking->reference,
            'email' => 'orang-lain@example.com',
        ])->assertSessionHasErrors('reference');

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_BOOKED, $room->fresh()->status);
    }

    public function test_approved_booking_is_converted_to_a_contract_and_cannot_be_reused(): void
    {
        Storage::fake('local');

        $admin = $this->admin();
        $booking = $this->createBooking();

        $this->actingAs($admin)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertRedirect();

        $payload = [
            'booking_id' => $booking->id,
            'name' => $booking->name,
            'email' => $booking->email,
            'phone' => $booking->phone,
            'password' => 'password123',
            'emergency_contact' => 'Ibu Penghuni 0812000000',
            'room_id' => $booking->room_id,
            'start_date' => $booking->move_in_date->toDateString(),
            'end_date' => $booking->move_in_date->copy()->addMonths($booking->duration_months)->toDateString(),
            'due_day' => 5,
            'status' => Contract::STATUS_ACTIVE,
            'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
        ];

        $this->actingAs($admin)
            ->post(route('admin.contracts.store'), $payload)
            ->assertRedirect(route('admin.contracts.index'));

        $booking->refresh();
        $contract = Contract::where('booking_id', $booking->id)->firstOrFail();

        $this->assertSame(Booking::STATUS_CONVERTED, $booking->status);
        $this->assertNull($booking->expires_at);
        $this->assertSame($booking->room_id, $contract->room_id);
        $this->assertSame(Room::STATUS_OCCUPIED, $booking->room->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'event' => AuditLog::EVENT_BOOKING_CONVERTED,
            'auditable_type' => Booking::class,
            'auditable_id' => $booking->id,
        ]);

        // The unique booking_id and converted status both prevent a second
        // contract from reusing the same booking.
        $reusePayload = array_merge($payload, ['email' => 'orang-baru@example.com']);

        $this->actingAs($admin)
            ->post(route('admin.contracts.store'), $reusePayload)
            ->assertSessionHasErrors('booking_id');

        $this->assertSame(1, Contract::where('booking_id', $booking->id)->count());
    }

    public function test_booking_submission_confirms_by_email_and_whatsapp(): void
    {
        Notification::fake();
        Queue::fake();

        $booking = $this->createBooking();

        Notification::assertSentOnDemand(
            BookingStatusNotification::class,
            fn (BookingStatusNotification $notification, array $channels, $notifiable) => $notification->event === BookingStatusNotification::EVENT_CREATED
                && $notification->booking->is($booking)
                && ($notifiable->routes['mail'] ?? null) === $booking->email,
        );

        Queue::assertPushed(SendWhatsAppMessage::class, function (SendWhatsAppMessage $job) use ($booking) {
            return $job->target === $booking->phone
                && str_contains($job->message, $booking->reference)
                && str_contains(strtolower($job->message), 'sudah kami terima');
        });
    }

    public function test_approval_and_rejection_send_applicant_notifications(): void
    {
        Notification::fake();
        Queue::fake();

        $admin = $this->admin();
        $approved = $this->createBooking(['email' => 'approve@example.com', 'phone' => '081200000001']);
        $rejected = $this->createBooking(['email' => 'reject@example.com', 'phone' => '081200000002']);

        $this->actingAs($admin)->patch(route('admin.bookings.approve', $approved), [
            'admin_note' => 'Silakan datang ke kantor.',
        ])->assertRedirect();

        $this->actingAs($admin)->patch(route('admin.bookings.reject', $rejected), [
            'admin_note' => 'Kamar sudah terisi.',
        ])->assertRedirect();

        Notification::assertSentOnDemand(
            BookingStatusNotification::class,
            fn (BookingStatusNotification $notification, array $channels, $notifiable) => $notification->event === BookingStatusNotification::EVENT_APPROVED
                && $notification->booking->is($approved)
                && ($notifiable->routes['mail'] ?? null) === 'approve@example.com',
        );

        Notification::assertSentOnDemand(
            BookingStatusNotification::class,
            fn (BookingStatusNotification $notification, array $channels, $notifiable) => $notification->event === BookingStatusNotification::EVENT_REJECTED
                && $notification->booking->is($rejected)
                && ($notifiable->routes['mail'] ?? null) === 'reject@example.com',
        );

        Queue::assertPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job) => $job->target === '081200000001'
            && str_contains($job->message, 'DISETUJUI'));

        Queue::assertPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job) => $job->target === '081200000002'
            && str_contains($job->message, 'belum dapat disetujui'));
    }
}
