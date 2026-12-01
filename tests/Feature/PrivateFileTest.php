<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateFileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Storage::fake('local');
        Storage::disk('local')->put('ktp/own.jpg', 'dummy-ktp');
    }

    public function test_guest_cannot_view_private_file(): void
    {
        $this->get('/files/ktp/own.jpg')->assertRedirect(route('login'));
    }

    public function test_admin_and_owner_can_view_private_ktp(): void
    {
        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();
        $property = Property::firstOrFail();
        $room = Room::where('property_id', $property->id)->firstOrFail();

        Contract::create([
            'user_id' => $tenant->id,
            'room_id' => $room->id,
            'start_date' => now(),
            'end_date' => now()->addYear(),
            'due_day' => 5,
            'ktp_photo_path' => 'ktp/own.jpg',
            'emergency_contact' => '081234567890',
            'status' => Contract::STATUS_ACTIVE,
        ]);

        $this->actingAs($tenant)->get('/files/ktp/own.jpg')->assertOk();
        $this->actingAs(User::where('email', 'admin@kost.test')->firstOrFail())
            ->get('/files/ktp/own.jpg')
            ->assertOk();
    }

    public function test_other_tenant_cannot_view_private_ktp(): void
    {
        $other = User::factory()->create(['role' => User::ROLE_TENANT]);

        $this->actingAs($other)->get('/files/ktp/own.jpg')->assertForbidden();
    }
}
