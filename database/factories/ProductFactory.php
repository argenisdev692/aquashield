<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Models\Product;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /** @var class-string<Product> */
    protected $model = Product::class;

    /**
     * @return array{
     *     product_category_id: Factory<CategoryProduct>,
     *     product_name: string,
     *     product_description: string,
     *     price: string,
     *     unit: string,
     *     order_position: null
     * }
     */
    public function definition(): array
    {
        return [
            'product_category_id' => CategoryProduct::factory(),
            'product_name' => fake()->words(3, true),
            'product_description' => fake()->sentence(),
            'price' => number_format(fake()->randomFloat(2, 0, 5000), 2, '.', ''),
            'unit' => fake()->randomElement(['EA', 'SF', 'SQF', 'HR', 'UND']),
            'order_position' => null,
        ];
    }
}
