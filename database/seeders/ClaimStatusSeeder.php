<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

class ClaimStatusSeeder extends Seeder
{
    use SeedsCatalogRows;

    /** @var array<string, string> name => background colour (stored data, not a UI token) */
    private const array STATUSES = [
        'New' => '#4CAF50',
        'Initial Review' => '#2196F3',
        'Additional Information Required' => '#FFC107',
        'Awaiting Documentation' => '#FF9800',
        'Under Investigation' => '#9C27B0',
        'Medical Evaluation' => '#00BCD4',
        'In Negotiation' => '#795548',
        'Partially Approved' => '#8BC34A',
        'Approved' => '#4CAF50',
        'Payment Processing' => '#009688',
        'Paid' => '#3F51B5',
        'Rejected' => '#F44336',
        'Under Appeal' => '#FF5722',
        'Closed' => '#607D8B',
        'Reopened' => '#E91E63',
        'In Litigation' => '#9E9E9E',
        'Waiting for Third Party' => '#CDDC39',
        'Cancelled' => '#FF5252',
        'Duplicate' => '#7C4DFF',
        'Suspended' => '#DC2626',
    ];

    public function run(): void
    {
        $rows = [];

        foreach (self::STATUSES as $name => $color) {
            $rows[] = ['claim_status_name' => $name, 'background_color' => $color];
        }

        $this->insertMissing('claim_status', ['claim_status_name'], $rows);
    }
}
