<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

class CategoryProductSeeder extends Seeder
{
    use SeedsCatalogRows;

    /**
     * Ordered: ProductSeeder refers to a category by its position (1-based).
     *
     * @var list<string>
     */
    public const array CATEGORIES = [
        'Material Removal',
        'Consumible',
        'Content Movement',
        'Administrative',
        'PPE',
        'Equipment',
        'Products',
        'Services',
    ];

    public function run(): void
    {
        $rows = [];

        foreach (self::CATEGORIES as $category) {
            $rows[] = ['category_product_name' => $category];
        }

        $this->insertMissing('category_products', ['category_product_name'], $rows);
    }
}
