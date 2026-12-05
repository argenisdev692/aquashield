<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Zones\Enums\ZoneType;
use Modules\Zones\Models\Zone;

/**
 * @extends Factory<Zone>
 */
class ZoneFactory extends Factory
{
    /** @var class-string<Zone> */
    protected $model = Zone::class;

    /**
     * @return array{
     *     zone_name: string,
     *     zone_type: ZoneType,
     *     code: string,
     *     description: string,
     *     user_id: null
     * }
     */
    public function definition(): array
    {
        return [
            'zone_name' => fake()->unique()->words(3, true),
            'zone_type' => fake()->randomElement(ZoneType::cases()),
            'code' => fake()->unique()->regexify('[A-Z]{8}'),
            'description' => fake()->sentence(),
            'user_id' => null,
        ];
    }
}
