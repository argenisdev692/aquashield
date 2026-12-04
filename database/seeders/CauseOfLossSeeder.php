<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

class CauseOfLossSeeder extends Seeder
{
    use SeedsCatalogRows;

    /** @var list<string> */
    private const array CAUSES = [
        'Hail', 'Wind', 'Hail & Wind', 'Hurricane Wind', 'Hurricane Flood', 'Flood', 'Fire',
        'Smoke', 'Fire & Smoke', 'Fallen Tree', 'Lightning', 'Tornado', 'Vandalism', 'Marine',
        'Water', 'Other',
    ];

    public function run(): void
    {
        $rows = [];

        foreach (self::CAUSES as $cause) {
            $rows[] = ['cause_loss_name' => $cause, 'severity' => 'low'];
        }

        $this->insertMissing('cause_of_losses', ['cause_loss_name'], $rows);
    }
}
