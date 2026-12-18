<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Claims\Models\Claim;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\Customers\Models\Property;
use Modules\TypeDamages\Models\TypeDamage;

/**
 * @extends Factory<Claim>
 */
class ClaimFactory extends Factory
{
    /** @var class-string<Claim> */
    protected $model = Claim::class;

    /**
     * @return array{
     *     property_id: PropertyFactory,
     *     type_damage_id: TypeDamageFactory,
     *     claim_status_id: ClaimStatusFactory,
     *     user_id_ref_by: UserFactory,
     *     claim_internal_id: string,
     *     policy_number: string,
     *     claim_number: null
     * }
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'type_damage_id' => TypeDamage::factory(),
            'claim_status_id' => ClaimStatus::factory(),
            'user_id_ref_by' => User::factory(),
            'claim_internal_id' => 'AQ-'.fake()->unique()->numerify('######'),
            'policy_number' => 'POL-'.fake()->numerify('########'),
            'claim_number' => null,
        ];
    }
}
