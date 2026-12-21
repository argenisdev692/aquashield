<?php

declare(strict_types=1);

namespace Modules\Estimates\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\EstimateAccess;
use Modules\Estimates\Support\EstimateWriter;
use Shared\Support\StaleEditRule;

/** Saves a draft. Anything already sent or decided stays as it was. */
final readonly class UpdateEstimateAction
{
    public function __construct(
        private EstimateAccess $access,
        private EstimateWriter $writer,
    ) {}

    /**
     * @param array<string, mixed> $input validated by `UpdateEstimateRequest`
     *
     * @throws ValidationException
     */
    public function execute(User $actor, string $uuid, array $input): Estimate
    {
        $id = $this->access->find($actor, $uuid)->id;

        return DB::transaction(function () use ($id, $input): Estimate {
            $estimate = Estimate::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($estimate->status !== EstimateStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Only a draft can be changed.']);
            }

            StaleEditRule::assertUnchanged($estimate->updated_at, is_string($input['updated_at'] ?? null) ? $input['updated_at'] : null);
            $this->writer->write($estimate, $input);

            return $estimate;
        }, attempts: 3);
    }
}
