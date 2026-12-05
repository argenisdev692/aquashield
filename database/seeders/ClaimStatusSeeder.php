<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

class ClaimStatusSeeder extends Seeder
{
    use SeedsCatalogRows;

    /*
     * One colour per claim stage; the name tells the exact status. Each reads
     * with white text (4.5:1) and stands out on the light and dark cards (3:1).
     */
    private const string INTAKE = '#0077A8';

    private const string IN_PROGRESS = '#2563EB';

    private const string WAITING = '#B45309';

    private const string APPROVED = '#067A5B';

    private const string DISPUTE = '#8250E6';

    private const string NEGATIVE = '#D61F4A';

    private const string INACTIVE = '#587091';

    /** @var array<string, string> name => background colour (stored data, not a UI token) */
    private const array STATUSES = [
        'New' => self::INTAKE,
        'Initial Review' => self::INTAKE,
        'Additional Information Required' => self::WAITING,
        'Awaiting Documentation' => self::WAITING,
        'Under Investigation' => self::IN_PROGRESS,
        'Medical Evaluation' => self::IN_PROGRESS,
        'In Negotiation' => self::IN_PROGRESS,
        'Partially Approved' => self::APPROVED,
        'Approved' => self::APPROVED,
        'Payment Processing' => self::APPROVED,
        'Paid' => self::APPROVED,
        'Rejected' => self::NEGATIVE,
        'Under Appeal' => self::DISPUTE,
        'Closed' => self::INACTIVE,
        'Reopened' => self::INTAKE,
        'In Litigation' => self::DISPUTE,
        'Waiting for Third Party' => self::WAITING,
        'Cancelled' => self::INACTIVE,
        'Duplicate' => self::INACTIVE,
        'Suspended' => self::WAITING,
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
