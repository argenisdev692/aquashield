<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Shared\Domain\Enums\Severity;

/**
 * @extends Factory<CauseOfLoss>
 */
class CauseOfLossFactory extends Factory
{
    /** @var class-string<CauseOfLoss> */
    protected $model = CauseOfLoss::class;

    /**
     * @return array{
     *     cause_loss_name: string,
     *     description: string,
     *     severity: Severity,
     * }
     */
    public function definition(): array
    {
        return [
            'cause_loss_name' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'severity' => Severity::Low,
        ];
    }
}
