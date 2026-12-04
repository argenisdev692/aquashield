<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Domain\Enums\Severity;

/**
 * @extends Factory<TypeDamage>
 */
class TypeDamageFactory extends Factory
{
    /** @var class-string<TypeDamage> */
    protected $model = TypeDamage::class;

    /**
     * @return array{
     *     type_damage_name: string,
     *     description: string,
     *     severity: Severity,
     * }
     */
    public function definition(): array
    {
        return [
            'type_damage_name' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'severity' => Severity::Low,
        ];
    }
}
