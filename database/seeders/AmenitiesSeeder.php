<?php

namespace Database\Seeders;

use App\Models\Amenity;
use Illuminate\Database\Seeder;

class AmenitiesSeeder extends Seeder
{
    public function run(): void
    {
        // Amenities used to carry an emoji icon. Nothing displays that icon any
        // more, so only the name is seeded and the column takes its own default.
        $defaults = [
            'AC',
            'Lockers',
            'Shower',
        ];

        $others = [
            'Parking',
            'Trainer',
            'Free Weights',
            'Pool',
            'Yoga Room',
            'Protein Bar',
            'TV / Music',
            'WiFi',
            'Towel Service',
        ];

        foreach ($defaults as $name) {
            Amenity::firstOrCreate(
                ['name' => $name],
                ['is_default' => true]
            );
        }

        foreach ($others as $name) {
            Amenity::firstOrCreate(
                ['name' => $name],
                ['is_default' => false]
            );
        }
    }
}
