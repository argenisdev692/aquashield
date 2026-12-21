<?php

declare(strict_types=1);

namespace Modules\Estimates\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\EstimateAccess;

/** Soft deletes one draft or rejected estimate. */
final readonly class DeleteEstimateAction
{
    public function __construct(private EstimateAccess $access) {}

    /** @throws ValidationException */
    public function execute(User $actor, string $uuid): void
    {
        $id = $this->access->find($actor, $uuid)->id;

        // The status is filtered under the row lock, so an approval cannot slip in between.
        if (Estimate::query()->whereKey($id)->deletable()->deleteEach([$uuid]) === 0) {
            throw ValidationException::withMessages(['status' => 'Only a draft or rejected estimate can be deleted.']);
        }
    }
}
