<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PoinSatuFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_public_booking_marks_room_booked_notifies_admin_and_admin_can_approve_or_reject(): void
    {
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $this->post(route('bookings.store'), [
            'room_id' => $room->id,
            'name' => 'Budi Calon Penghuni',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
            'move_in_date' => now()->addDays(3)->toDateString(),
            'duration_months' => 6,
            'notes' => 'Survei besok jam 4',
        ])->assertRedirect(route('home'));

        $booking = Booking::where('email', 'budi@example.com')->firstOrFail();
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertSame(Room::STATUS_BOOKED, $room->fresh()->status);

        $this->assertSame(
            1,
            $admin->notifications()->where('data->kind', 'booking.created')->count(),
        );

        // Second booking attempt on the same room must fail because room is now booked.
        $this->post(route('bookings.store'), [
            'room_id' => $room->id,
            'name' => 'Orang Lain',
            'email' => 'lain@example.com',
            'phone' => '081299999999',
            'move_in_date' => now()->addDays(4)->toDateString(),
            'duration_months' => 3,
        ])->assertSessionHasErrors('room_id');

        $this->actingAs($admin)
            ->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertSee('Budi Calon Penghuni');

        // Rejecting returns the room back to available.
        $this->actingAs($admin)
            ->patch(route('admin.bookings.reject', $booking))
            ->assertRedirect();

        $this->assertSame(Booking::STATUS_REJECTED, $booking->fresh()->status);
        $this->assertSame(Room::STATUS_AVAILABLE, $room->fresh()->status);

        // New booking approved keeps room booked.
        $this->post(route('bookings.store'), [
            'room_id' => $room->id,
            'name' => 'Siti Calon Penghuni',
            'email' => 'siti@example.com',
            'phone' => '081211112222',
            'move_in_date' => now()->addDays(2)->toDateString(),
            'duration_months' => 12,
        ])->assertRedirect(route('home'));

        $approvedBooking = Booking::where('email', 'siti@example.com')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('admin.bookings.approve', $approvedBooking))
            ->assertRedirect();

        $this->assertSame(Booking::STATUS_APPROVED, $approvedBooking->fresh()->status);
        $this->assertSame(Room::STATUS_BOOKED, $room->fresh()->status);

        $this->actingAs($admin)
            ->get(route('admin.bookings.index'))
            ->assertOk()
            ->assertSee('Buat Kontrak');

        $this->actingAs($admin)
            ->get(route('admin.contracts.create', ['booking_id' => $approvedBooking->id]))
            ->assertOk()
            ->assertSee('Siti Calon Penghuni')
            ->assertSee('siti@example.com')
            ->assertSee('[Booked]');

        Storage::fake('local');

        // Without booking_id, booked room cannot be contracted directly.
        $this->actingAs($admin)
            ->post(route('admin.contracts.store'), [
                'name' => 'Siti Calon Penghuni',
                'email' => 'siti@example.com',
                'phone' => '081211112222',
                'password' => 'password123',
                'emergency_contact' => 'Ibu Siti 0812000000',
                'room_id' => $room->id,
                'start_date' => $approvedBooking->move_in_date->toDateString(),
                'end_date' => $approvedBooking->move_in_date->copy()->addMonths(12)->toDateString(),
                'due_day' => 5,
                'status' => Contract::STATUS_ACTIVE,
                'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
            ])
            ->assertSessionHasErrors('room_id');

        // With booking_id, booked room converts cleanly to occupied contract.
        $this->actingAs($admin)
            ->post(route('admin.contracts.store'), [
                'booking_id' => $approvedBooking->id,
                'name' => 'Siti Calon Penghuni',
                'email' => 'siti@example.com',
                'phone' => '081211112222',
                'password' => 'password123',
                'emergency_contact' => 'Ibu Siti 0812000000',
                'room_id' => $room->id,
                'start_date' => $approvedBooking->move_in_date->toDateString(),
                'end_date' => $approvedBooking->move_in_date->copy()->addMonths(12)->toDateString(),
                'due_day' => 5,
                'status' => Contract::STATUS_ACTIVE,
                'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
            ])
            ->assertRedirect(route('admin.contracts.index'));

        $this->assertSame(Room::STATUS_OCCUPIED, $room->fresh()->status);
        $this->assertDatabaseHas('contracts', [
            'room_id' => $room->id,
            'status' => Contract::STATUS_ACTIVE,
        ]);
    }

    public function test_admin_can_upload_and_remove_multiple_gallery_photos_on_room(): void
    {
        Storage::fake('public');

        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $property = Property::firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.properties.rooms.store', $property), [
                'room_number' => 'G-99',
                'type' => 'Deluxe',
                'price_monthly' => 2200000,
                'status' => Room::STATUS_AVAILABLE,
                'photo' => UploadedFile::fake()->image('cover.jpg'),
                'photos' => [
                    UploadedFile::fake()->image('galeri-1.jpg'),
                    UploadedFile::fake()->image('galeri-2.jpg'),
                ],
            ])
            ->assertRedirect(route('admin.properties.rooms.index', $property));

        $room = Room::where('room_number', 'G-99')->with('photos')->firstOrFail();
        $this->assertNotNull($room->photo_path);
        $this->assertCount(2, $room->photos);
        $this->assertCount(3, $room->allPhotoPaths());

        foreach ($room->allPhotoPaths() as $path) {
            Storage::disk('public')->assertExists($path);
        }

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('G-99');

        $firstGallery = $room->photos->first();

        $this->actingAs($admin)
            ->put(route('admin.properties.rooms.update', [$property, $room]), [
                'room_number' => 'G-99',
                'type' => 'Deluxe',
                'price_monthly' => 2200000,
                'status' => Room::STATUS_AVAILABLE,
                'remove_photos' => [$firstGallery->id],
            ])
            ->assertRedirect(route('admin.properties.rooms.index', $property));

        $room->refresh()->load('photos');
        $this->assertCount(1, $room->photos);
        Storage::disk('public')->assertMissing($firstGallery->path);
    }

    public function test_mark_overdue_applies_automatic_late_fee_once_and_sends_whatsapp(): void
    {
        config()->set('billing.late_fee_amount', 50000);
        config()->set('billing.late_fee_type', 'fixed');
        config()->set('whatsapp.token', 'test-fonnte-token');
        config()->set('whatsapp.enabled', true);

        Http::fake(['*fonnte*' => Http::response(['status' => true], 200)]);

        $tenant = User::factory()->create([
            'role' => User::ROLE_TENANT,
            'phone' => '081234567890',
        ]);
        $room = Room::where('status', Room::STATUS_AVAILABLE)->firstOrFail();

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $invoice = Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-LATE-001',
            'billing_month' => now()->startOfMonth(),
            'base_amount' => 1500000,
            'additional_fee' => 0,
            'total_amount' => 1500000,
            'due_date' => now()->subDay()->toDateString(),
            'status' => Invoice::STATUS_UNPAID,
        ]);

        $this->artisan('invoices:mark-overdue')->assertSuccessful();
        $this->artisan('invoices:mark-overdue')->assertSuccessful();

        $invoice->refresh();
        $this->assertSame(Invoice::STATUS_OVERDUE, $invoice->status);
        $this->assertEquals(50000, (float) $invoice->additional_fee);
        $this->assertEquals(1550000, (float) $invoice->total_amount);
        $this->assertStringContainsString('Denda keterlambatan otomatis', (string) $invoice->additional_note);

        $this->assertDatabaseHas('audit_logs', [
            'event' => AuditLog::EVENT_INVOICE_UPDATED,
            'auditable_type' => Invoice::class,
            'auditable_id' => $invoice->id,
        ]);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request['message'], 'INV-LATE-001') && str_contains($request['message'], 'jatuh tempo'));
    }

    public function test_contracts_expire_sends_whatsapp_when_contract_ends(): void
    {
        config()->set('whatsapp.token', 'test-fonnte-token');
        config()->set('whatsapp.enabled', true);

        Http::fake(['*fonnte*' => Http::response(['status' => true], 200)]);

        $tenant = User::factory()->create([
            'role' => User::ROLE_TENANT,
            'phone' => '081234567890',
        ]);
        $property = Property::firstOrFail();
        $room = Room::create([
            'property_id' => $property->id,
            'room_number' => 'EXP-01',
            'type' => 'Standard',
            'price_monthly' => 1500000,
            'status' => Room::STATUS_OCCUPIED,
        ]);

        Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonths(6)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
            'due_day' => 5,
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $this->artisan('contracts:expire')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request['message'], 'EXP-01') && str_contains($request['message'], 'telah berakhir'));
    }
}
