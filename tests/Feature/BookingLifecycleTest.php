<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Contract;
use App\Models\Room;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingLifecycleTest extends TestCase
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

    public function test_public_booking_gets_an_expiry_deadline(): void
    {
        $booking = $this->createBooking();

        $this->assertNotNull($booking->expires_at);
        $this->assertTrue(
            $booking->expires_at->between(
                now()->addHours(47),
                now()->addHours(49),
            ),
        );
    }

    public function test_admin_booking_page_exposes_an_admin_note_field(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $this->createBooking();

        $this->actingAs($admin)
            ->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertSee('name="admin_note"', false);
    }

    public function test_admin_note_is_saved_when_reviewing_a_booking(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();

        $approved = $this->createBooking(['email' => 'approve@example.com']);
        $this->actingAs($admin)
            ->patch(route('admin.bookings.approve', $approved), ['admin_note' => 'Silakan datang ke kantor.'])
            ->assertRedirect();

        $this->assertSame('Silakan datang ke kantor.', $approved->fresh()->admin_note);

        $rejected = $this->createBooking(['email' => 'reject@example.com']);
        $this->actingAs($admin)
            ->patch(route('admin.bookings.reject', $rejected), ['admin_note' => 'Kamar sudah terisi.'])
            ->assertRedirect();

        $this->assertSame('Kamar sudah terisi.', $rejected->fresh()->admin_note);
    }

    public function test_admin_cancel_releases_a_pending_booking(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $booking = $this->createBooking();
        $room = $booking->room;

        $this->assertSame(Room::STATUS_BOOKED, $room->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.bookings.cancel', $booking))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_AVAILABLE, $room->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'event' => AuditLog::EVENT_BOOKING_CANCELLED,
            'auditable_type' => Booking::class,
            'auditable_id' => $booking->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_admin_can_cancel_an_approved_booking_before_contract_is_created(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $booking = $this->createBooking();
        $room = $booking->room;

        $this->actingAs($admin)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertRedirect();

        $this->assertSame(Booking::STATUS_APPROVED, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_BOOKED, $room->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.bookings.cancel', $booking))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_AVAILABLE, $room->fresh()->status);
    }

    public function test_admin_cannot_release_room_held_by_a_pending_booking(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $booking = $this->createBooking();
        $room = $booking->room;

        $this->actingAs($admin)
            ->patch(route('admin.rooms.status', $room), ['status' => Room::STATUS_AVAILABLE])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Room::STATUS_BOOKED, $room->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        // The room must stay unbookable while the pending booking still holds it.
        $this->post(route('bookings.store'), [
            'room_id' => $room->id,
            'name' => 'Penyusup',
            'email' => 'penyusup@example.com',
            'phone' => '081200000001',
            'move_in_date' => now()->addDays(5)->toDateString(),
            'duration_months' => 3,
        ])->assertSessionHasErrors('room_id');
    }

    public function test_admin_cannot_release_room_held_by_an_approved_booking(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $booking = $this->createBooking();
        $room = $booking->room;

        $this->actingAs($admin)
            ->patch(route('admin.bookings.approve', $booking))
            ->assertRedirect();

        $this->actingAs($admin)
            ->patch(route('admin.rooms.status', $room), ['status' => Room::STATUS_AVAILABLE])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Room::STATUS_BOOKED, $room->fresh()->status);
        $this->assertSame(Booking::STATUS_APPROVED, $booking->fresh()->status);
    }

    public function test_admin_cannot_release_booked_room_through_the_edit_form(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $booking = $this->createBooking();
        $room = $booking->room;

        $this->actingAs($admin)
            ->put(route('admin.rooms.update', $room), [
                'property_id' => $room->property_id,
                'room_number' => $room->room_number,
                'type' => $room->type,
                'price_monthly' => $room->price_monthly,
                'facilities' => $room->facilities,
                'status' => Room::STATUS_AVAILABLE,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Room::STATUS_BOOKED, $room->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_admin_cannot_cancel_a_finished_booking(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $booking = $this->createBooking();

        $this->actingAs($admin)->patch(route('admin.bookings.reject', $booking));

        $this->actingAs($admin)
            ->patch(route('admin.bookings.cancel', $booking))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Booking::STATUS_REJECTED, $booking->fresh()->status);
    }

    public function test_tenant_cannot_cancel_a_booking(): void
    {
        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $booking = $this->createBooking();

        $this->actingAs($tenant)
            ->patch(route('admin.bookings.cancel', $booking))
            ->assertForbidden();

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_BOOKED, $booking->room->fresh()->status);
    }

    public function test_command_cancels_overdue_booking_and_notifies_admin(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $booking = $this->createBooking();
        $room = $booking->room;

        $booking->update(['expires_at' => now()->subMinute()]);

        $this->artisan('bookings:expire')
            ->expectsOutputToContain('1 dibatalkan otomatis')
            ->assertSuccessful();

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_AVAILABLE, $room->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'event' => AuditLog::EVENT_BOOKING_EXPIRED,
            'auditable_type' => Booking::class,
            'auditable_id' => $booking->id,
            'user_id' => null,
        ]);

        $this->assertSame(
            1,
            $admin->notifications()->where('data->kind', 'booking.expired')->count(),
        );
    }

    public function test_command_keeps_booking_before_its_deadline(): void
    {
        $booking = $this->createBooking();

        $this->artisan('bookings:expire')->assertSuccessful();

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_BOOKED, $booking->room->fresh()->status);
    }

    public function test_command_does_not_release_room_with_an_active_contract(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $booking = $this->createBooking();
        $room = $booking->room;

        $this->actingAs($admin)->patch(route('admin.bookings.approve', $booking));

        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(6)->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '081200000000',
            'status' => Contract::STATUS_ACTIVE,
        ]);
        $room->update(['status' => Room::STATUS_OCCUPIED]);

        $booking->update(['expires_at' => now()->subMinute()]);

        $this->artisan('bookings:expire')->assertSuccessful();

        $this->assertSame(Booking::STATUS_APPROVED, $booking->fresh()->status);
        $this->assertNull($booking->fresh()->expires_at);
        $this->assertSame(Room::STATUS_OCCUPIED, $room->fresh()->status);
    }

    public function test_scheduler_registers_bookings_expire_hourly(): void
    {
        $events = collect(app(Schedule::class)->events());

        $event = $events->first(fn ($item) => str_contains((string) $item->command, 'bookings:expire'));

        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
