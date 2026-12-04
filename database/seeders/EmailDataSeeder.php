<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

/**
 * Public company mailboxes, as published on aquashieldrestorationusa.com
 * (read 2026-12-04). The site lists no collections or admin address.
 */
class EmailDataSeeder extends Seeder
{
    use SeedsCatalogRows;

    public function run(): void
    {
        $this->insertMissing('email_data', ['email'], [
            [
                'description' => 'General information',
                'email' => 'info@aquashieldrestorationusa.com',
                'phone' => '+17135876423',
                'type' => 'Info',
                'user_id' => $this->ownerId(),
            ],
        ]);
    }
}
