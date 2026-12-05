<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ClaimStatuses\Models\ClaimStatus;

/**
 * @extends Factory<ClaimStatus>
 */
class ClaimStatusFactory extends Factory
{
    /** @var class-string<ClaimStatus> */
    protected $model = ClaimStatus::class;

    /**
     * @return array{
     *     claim_status_name: string,
     *     background_color: string,
     * }
     */
    public function definition(): array
    {
        return [
            'claim_status_name' => fake()->unique()->words(3, true),
            'background_color' => strtoupper(fake()->hexColor()),
        ];
    }
}
