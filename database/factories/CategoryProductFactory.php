<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Products\Models\CategoryProduct;

/**
 * @extends Factory<CategoryProduct>
 */
class CategoryProductFactory extends Factory
{
    /** @var class-string<CategoryProduct> */
    protected $model = CategoryProduct::class;

    /** @return array{category_product_name: string} */
    public function definition(): array
    {
        return ['category_product_name' => fake()->unique()->words(3, true)];
    }
}
