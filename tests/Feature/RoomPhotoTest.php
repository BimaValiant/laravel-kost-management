<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RoomPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_upload_room_photo_and_it_shows_on_public_catalog(): void
    {
        Storage::fake('public');
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $property = Property::firstOrFail();

        $response = $this->actingAs($admin)->post(route('admin.rooms.store'), [
            'property_id' => $property->id,
            'room_number' => 'Z-99',
            'type' => 'Deluxe',
            'price_monthly' => 2000000,
            'status' => Room::STATUS_AVAILABLE,
            'facilities' => ['AC'],
            'photo' => UploadedFile::fake()->image('room.jpg', 1200, 800),
        ]);

        $response->assertRedirect(route('admin.rooms.index'));
        $room = Room::where('room_number', 'Z-99')->firstOrFail();
        $this->assertNotNull($room->photo_path);
        Storage::disk('public')->assertExists($room->photo_path);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('storage/'.$room->photo_path, false);
    }

    public function test_admin_can_remove_room_photo(): void
    {
        Storage::fake('public');
        $admin = User::where('email', 'admin@kost.test')->firstOrFail();
        $room = Room::firstOrFail();
        $room->update(['photo_path' => UploadedFile::fake()->image('old.jpg')->store('rooms', 'public')]);
        Storage::disk('public')->assertExists($room->photo_path);

        $this->actingAs($admin)->put(route('admin.rooms.update', $room), [
            'property_id' => $room->property_id,
            'room_number' => $room->room_number,
            'type' => $room->type,
            'price_monthly' => $room->price_monthly,
            'status' => $room->status,
            'facilities' => $room->facilities ?? [],
            'remove_photo' => '1',
        ])->assertRedirect(route('admin.rooms.index'));

        $this->assertNull($room->fresh()->photo_path);
    }
}
