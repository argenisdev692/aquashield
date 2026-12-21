<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Enums\EstimateType;
use Modules\Estimates\Models\Estimate;

/** @extends Factory<Estimate> */
final class EstimateFactory extends Factory
{
    protected $model = Estimate::class;

    /**
     * @return array{
     *     claim_id: Factory<Claim>,
     *     sequence: int,
     *     type: EstimateType,
     *     status: EstimateStatus,
     *     created_by: Factory<User>
     * }
     */
    public function definition(): array
    {
        return [
            'claim_id' => Claim::factory(),
            'sequence' => 1,
            'type' => EstimateType::Mitigation,
            'status' => EstimateStatus::Draft,
            'created_by' => User::factory(),
        ];
    }
}
