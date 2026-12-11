<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\EsxFiles\Models\EsxFile;

/**
 * @extends Factory<EsxFile>
 */
class EsxFileFactory extends Factory
{
    /** @var class-string<EsxFile> */
    protected $model = EsxFile::class;

    /**
     * @return array{
     *     file_name: string,
     *     file_path: string,
     *     file_size: int,
     *     uploaded_by: UserFactory
     * }
     */
    public function definition(): array
    {
        return [
            'file_name' => fake()->words(3, true),
            'file_path' => 'esx-files/'.Str::uuid7().'/estimate.esx',
            'file_size' => fake()->numberBetween(1_000, 5_000_000),
            'uploaded_by' => User::factory(),
        ];
    }
}
