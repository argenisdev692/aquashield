<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Models\TaxPayee;

/** @extends Factory<TaxPayee> */
final class TaxPayeeFactory extends Factory
{
    protected $model = TaxPayee::class;

    /** @return array{kind: PayeeKind, display_name: string} */
    public function definition(): array
    {
        return ['kind' => PayeeKind::Vendor, 'display_name' => fake()->company()];
    }
}
