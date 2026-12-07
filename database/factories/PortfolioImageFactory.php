<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\PortfolioImage;

/**
 * @extends Factory<PortfolioImage>
 */
class PortfolioImageFactory extends Factory
{
    /** @var class-string<PortfolioImage> */
    protected $model = PortfolioImage::class;

    /**
     * @return array{portfolio_id: Factory<Portfolio>, path: string, position: int}
     */
    public function definition(): array
    {
        return [
            'portfolio_id' => Portfolio::factory(),
            'path' => 'portfolios/'.Str::uuid7().'.webp',
            'position' => 0,
        ];
    }
}
