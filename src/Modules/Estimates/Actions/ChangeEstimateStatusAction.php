<?php

declare(strict_types=1);

namespace Modules\Estimates\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\EstimateAccess;
use Shared\Support\StaleEditRule;

/**
 * Moves an estimate along its life. Who may ask for which move is the route's
 * permission; which moves exist is `EstimateStatus`.
 */
final readonly class ChangeEstimateStatusAction
{
    public function __construct(private EstimateAccess $access) {}

    /**
     * @param string|null $seenAt the `updated_at` the person reviewed
     *
     * @throws ValidationException
     */
    public function execute(User $actor, string $uuid, EstimateStatus $next, ?string $seenAt = null): Estimate
    {
        $id = $this->access->find($actor, $uuid)->id;

        return DB::transaction(static function () use ($actor, $id, $next, $seenAt): Estimate {
            $estimate = Estimate::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! $estimate->status->canBecome($next)) {
                throw ValidationException::withMessages([
                    'status' => "A {$estimate->status->value} estimate cannot become {$next->value}.",
                ]);
            }

            $decided = $next === EstimateStatus::Approved || $next === EstimateStatus::Rejected;

            if ($decided) {
                // Whoever wrote the figures does not sign them off, whatever else they may do.
                if ($estimate->created_by === $actor->id) {
                    throw ValidationException::withMessages([
                        'status' => 'The author of an estimate cannot approve or reject it.',
                    ]);
                }

                // A decision lands only on the version the person reviewed.
                if ($seenAt === null) {
                    throw ValidationException::withMessages([
                        'updated_at' => 'Send the updated_at you reviewed to approve or reject.',
                    ]);
                }
            }

            StaleEditRule::assertUnchanged($estimate->updated_at, $seenAt);

            if ($next !== EstimateStatus::Draft && $estimate->items()->doesntExist()) {
                throw ValidationException::withMessages(['status' => 'Add at least one line first.']);
            }

            $now = now()->toImmutable();

            $estimate->status = $next;
            $estimate->sent_at = match (true) {
                $next === EstimateStatus::Draft => null,
                $next === EstimateStatus::Sent => $now,
                default => $estimate->sent_at,
            };
            $estimate->decided_at = $decided ? $now : null;
            $estimate->decided_by = $decided ? $actor->id : null;
            $estimate->save();

            return $estimate;
        }, attempts: 3);
    }
}
