<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrphanFileCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_deleting_room_removes_cover_and_gallery_photos(): void
    {
        Storage::fake('public');

        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $property = Property::firstOrFail();

        Storage::disk('public')->put('rooms/cover.jpg', 'cover');
        Storage::disk('public')->put('rooms/gallery.jpg', 'gallery');

        $room = Room::create([
            'property_id' => $property->id,
            'room_number' => 'R-99',
            'type' => 'Standar',
            'price_monthly' => 1500000,
            'facilities' => [],
            'status' => Room::STATUS_AVAILABLE,
            'photo_path' => 'rooms/cover.jpg',
        ]);

        $gallery = $room->photos()->create([
            'path' => 'rooms/gallery.jpg',
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.rooms.destroy', $room))
            ->assertRedirect(route('admin.rooms.index'))
            ->assertSessionHas('success');

        $this->assertNull($room->fresh());
        $this->assertDatabaseMissing('room_photos', ['id' => $gallery->id]);
        Storage::disk('public')->assertMissing('rooms/cover.jpg');
        Storage::disk('public')->assertMissing('rooms/gallery.jpg');
    }

    public function test_deleting_contract_removes_ktp_photo(): void
    {
        Storage::fake('local');

        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('room_number', 'A-02')->firstOrFail();

        Storage::disk('local')->put('ktp/contract.jpg', 'ktp');

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subYear(),
            'end_date' => now()->subMonth(),
            'due_day' => 5,
            'ktp_photo_path' => 'ktp/contract.jpg',
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ENDED,
        ]);

        $contract->delete();

        $this->assertDatabaseMissing('contracts', ['id' => $contract->id]);
        Storage::disk('local')->assertMissing('ktp/contract.jpg');
    }

    public function test_deleting_tenant_removes_complaint_photos(): void
    {
        Storage::fake('local');

        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('room_number', 'A-02')->firstOrFail();

        Storage::disk('local')->put('complaints/tenant.jpg', 'photo');

        $complaint = Complaint::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'title' => 'Kerusakan',
            'description' => 'Deskripsi kerusakan.',
            'photo_path' => 'complaints/tenant.jpg',
            'status' => Complaint::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.tenants.destroy', $tenant))
            ->assertRedirect(route('admin.tenants.index'))
            ->assertSessionHas('success');

        $this->assertNull($tenant->fresh());
        $this->assertDatabaseMissing('complaints', ['id' => $complaint->id]);
        Storage::disk('local')->assertMissing('complaints/tenant.jpg');
    }

    public function test_rejected_contract_delete_keeps_its_ktp_photo(): void
    {
        Storage::fake('local');

        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $room = Room::where('room_number', 'A-02')->firstOrFail();

        Storage::disk('local')->put('ktp/restricted.jpg', 'ktp');

        $contract = Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now()->subYear(),
            'end_date' => now()->subMonth(),
            'due_day' => 5,
            'ktp_photo_path' => 'ktp/restricted.jpg',
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ENDED,
        ]);

        Invoice::create([
            'contract_id' => $contract->id,
            'invoice_number' => 'INV-FILE-0001',
            'billing_month' => now()->subMonth()->startOfMonth(),
            'base_amount' => $room->price_monthly,
            'additional_fee' => 0,
            'total_amount' => $room->price_monthly,
            'due_date' => now()->subMonth()->day(10),
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now()->subMonth(),
        ]);

        try {
            $contract->delete();
            $this->fail('Deleting a contract with invoices should be restricted by the database.');
        } catch (QueryException) {
            // expected
        }

        $this->assertDatabaseHas('contracts', ['id' => $contract->id]);
        Storage::disk('local')->assertExists('ktp/restricted.jpg');
    }
}
