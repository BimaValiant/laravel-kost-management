<?php

namespace Database\Seeders;

use App\Models\Property;
use App\Models\Room;
use Illuminate\Database\Seeder;

class PropertySeeder extends Seeder
{
    public function run(): void
    {
        $property = Property::firstOrCreate(
            ['name' => 'Kost Melati'],
            [
                'address' => 'Jl. Melati No. 12, Bandung, Jawa Barat',
                'description' => 'Kost putri dengan 5 kamar, lokasi strategis dekat kampus dan transportasi umum.',
            ],
        );

        $rooms = [
            [
                'room_number' => 'A-01',
                'type' => 'Standar',
                'price_monthly' => 1500000,
                'facilities' => ['Kamar Mandi Dalam', 'WiFi', 'Lemari'],
                'status' => Room::STATUS_OCCUPIED,
            ],
            [
                'room_number' => 'A-02',
                'type' => 'Standar',
                'price_monthly' => 1500000,
                'facilities' => ['Kamar Mandi Luar', 'WiFi', 'Lemari'],
                'status' => Room::STATUS_AVAILABLE,
            ],
            [
                'room_number' => 'A-03',
                'type' => 'Deluxe',
                'price_monthly' => 2100000,
                'facilities' => ['AC', 'Kamar Mandi Dalam', 'WiFi', 'Kasur'],
                'status' => Room::STATUS_BOOKED,
            ],
            [
                'room_number' => 'A-04',
                'type' => 'Deluxe',
                'price_monthly' => 2100000,
                'facilities' => ['AC', 'Kamar Mandi Dalam', 'WiFi'],
                'status' => Room::STATUS_MAINTENANCE,
            ],
            [
                'room_number' => 'A-05',
                'type' => 'Standar',
                'price_monthly' => 1500000,
                'facilities' => ['Kamar Mandi Luar', 'Lemari'],
                'status' => Room::STATUS_AVAILABLE,
            ],
        ];

        foreach ($rooms as $room) {
            Room::firstOrCreate(
                [
                    'property_id' => $property->id,
                    'room_number' => $room['room_number'],
                ],
                $room + ['property_id' => $property->id],
            );
        }
    }
}
