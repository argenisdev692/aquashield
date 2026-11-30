<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaExportEloquentModel;

/**
 * @extends Factory<SocialMediaExportEloquentModel>
 */
final class SocialMediaExportFactory extends Factory
{
    protected $model = SocialMediaExportEloquentModel::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => 'queued',
            'path' => null,
            'error' => null,
            'filters' => [],
            'expires_at' => null,
        ];
    }
}
