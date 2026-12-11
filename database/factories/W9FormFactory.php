<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\TaxDocuments\Enums\TinType;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;

/**
 * The number is an obvious placeholder: no real or realistic one belongs here.
 *
 * @extends Factory<W9Form>
 */
final class W9FormFactory extends Factory
{
    protected $model = W9Form::class;

    /**
     * @return array{
     *     tax_payee_id: TaxPayeeFactory,
     *     version: int,
     *     name: string,
     *     tin_type: TinType,
     *     tin: string
     * }
     */
    public function definition(): array
    {
        return [
            'tax_payee_id' => TaxPayee::factory(),
            'version' => 1,
            'name' => fake()->company(),
            'tin_type' => TinType::Ein,
            'tin' => '000000000',
        ];
    }

    public function signed(): static
    {
        return $this->state(['status' => W9Status::Signed, 'signed_at' => now()]);
    }
}
