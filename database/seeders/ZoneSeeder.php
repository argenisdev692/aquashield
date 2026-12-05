<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ZoneSeeder extends Seeder
{
    use SeedsCatalogRows;

    /** @var list<array{0: string, 1: string, 2: string, 3: string}> name, type, code, description */
    private const array ZONES = [
        ['Bathroom', 'interior', 'BATH', 'Bathroom area'],
        ['Kitchen', 'interior', 'KTCH', 'Kitchen area'],
        ['Bedroom', 'interior', 'BEDR', 'Standard bedroom'],
        ['Living Room', 'interior', 'LVRM', 'Main living area'],
        ['Dining Room', 'interior', 'DINR', 'Dining area'],
        ['Basement', 'interior', 'BSMT', 'Basement area'],
        ['Attic', 'interior', 'ATTC', 'Attic space'],
        ['Garage', 'interior', 'GARG', 'Garage area'],
        ['Laundry Room', 'interior', 'LDRY', 'Laundry area'],
        ['Hallway', 'interior', 'HALL', 'Hallway/Corridor'],
        ['Closet', 'interior', 'CLST', 'Storage closet'],
        ['Office', 'interior', 'OFFC', 'Home office'],
        ['Family Room', 'interior', 'FMRM', 'Family room'],
        ['Utility Room', 'interior', 'UTIL', 'Utility area'],
        ['Foyer/Entryway', 'interior', 'FOYR', 'Main entrance area'],
        ['Staircase', 'interior', 'STRS', 'Staircase area'],
        ['Crawl Space', 'interior', 'CRWL', 'Crawl space'],
        ['Study', 'interior', 'STDY', 'Study room'],
        ['Guest Room', 'interior', 'GRST', 'Guest bedroom'],
        ['Home Theater', 'interior', 'THTR', 'Home theater room'],
        ['Wine Cellar', 'interior', 'WINE', 'Wine storage area'],
        ['Gym', 'interior', 'GYMR', 'Home gym'],
        ['Workshop', 'interior', 'WKSP', 'Workshop area'],
        ['Storage Room', 'interior', 'STOR', 'Storage area'],
        ['Sunroom', 'interior', 'SUNR', 'Sunroom/Solarium'],
        ['Porch', 'exterior', 'PRCH', 'Porch area'],
        ['Patio', 'exterior', 'PATO', 'Patio area'],
        ['Deck', 'exterior', 'DECK', 'Deck area'],
        ['Exterior Walls', 'exterior', 'EXTW', 'Exterior walls'],
        ['Roof', 'roof', 'ROOF', 'Main roof area'],
        ['Front Roof', 'roof', 'FROF', 'Front section of roof'],
        ['Back Roof', 'roof', 'BROF', 'Back section of roof'],
        ['Left Roof', 'roof', 'LROF', 'Left section of roof'],
        ['Right Roof', 'roof', 'RROF', 'Right section of roof'],
        ['Valley', 'roof', 'VALY', 'Roof valley'],
        ['Ridge', 'roof', 'RIDG', 'Roof ridge'],
        ['Chimney', 'roof', 'CHIM', 'Chimney area'],
        ['Skylight', 'roof', 'SKYL', 'Skylight area'],
        ['Gutter', 'roof', 'GUTR', 'Gutter system'],
    ];

    public function run(): void
    {
        $ownerId = $this->ownerId();
        $rows = [];

        foreach (self::ZONES as [$name, $type, $code, $description]) {
            // The name is unique too: a zone whose code was edited is not new.
            if (DB::table('zones')->whereRaw('lower(zone_name) = ?', [mb_strtolower($name)])->exists()) {
                continue;
            }

            $rows[] = [
                'zone_name' => $name,
                'zone_type' => $type,
                'code' => $code,
                'description' => $description,
                'user_id' => $ownerId,
            ];
        }

        $this->insertMissing('zones', ['code'], $rows);
    }
}
