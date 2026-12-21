<?php

declare(strict_types=1);

namespace Modules\Estimates\Actions;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\EstimateWriter;
use Shared\Domain\Ports\ClaimDirectory;
use Shared\Domain\Ports\ScopeSheetDirectory;

/** Opens a draft estimate on a claim, or a supplement to an approved one. */
final readonly class CreateEstimateAction
{
    public function __construct(
        private ClaimDirectory $claims,
        private ScopeSheetDirectory $scopeSheets,
        private EstimateWriter $writer,
    ) {}

    /**
     * @param array<string, mixed> $input validated by `StoreEstimateRequest`
     *
     * @throws ValidationException
     */
    public function execute(User $actor, array $input): Estimate
    {
        $claimId = $this->claims->reach($actor->id, (string) $input['claim_uuid'])->id;

        if ($this->scopeSheets->registeredAmong([$claimId]) === []) {
            throw ValidationException::withMessages([
                'claim_uuid' => 'Register the scope sheet of this claim before estimating it.',
            ]);
        }

        return DB::transaction(function () use ($actor, $input, $claimId): Estimate {
            // Two drafts opened at once queue here, so neither takes the other's number.
            // A claim deleted since it was reached has no row to lock: nothing is opened on it.
            if (Claim::query()->whereKey($claimId)->lockForUpdate()->value('id') === null) {
                throw (new ModelNotFoundException)->setModel(Claim::class);
            }

            $estimate = new Estimate;
            $estimate->claim_id = $claimId;
            $estimate->created_by = $actor->id;
            $estimate->scope_sheet_revision = $this->scopeSheets->revision($claimId);
            $estimate->sequence = (int) Estimate::query()->withTrashed()->where('claim_id', $claimId)->max('sequence') + 1;

            if (is_string($input['parent_uuid'] ?? null)) {
                $this->supplement($estimate, $input['parent_uuid']);
            }

            $this->writer->write($estimate, $input);

            return $estimate;
        }, attempts: 3);
    }

    /** @throws ValidationException */
    private function supplement(Estimate $estimate, string $parentUuid): void
    {
        $parent = Estimate::query()
            ->where('uuid', $parentUuid)
            ->where('claim_id', $estimate->claim_id)
            ->where('status', EstimateStatus::Approved)
            ->whereNull('parent_estimate_id')
            ->first();

        if ($parent === null) {
            throw ValidationException::withMessages([
                'parent_uuid' => 'A supplement adds to an approved original estimate of the same claim.',
            ]);
        }

        $estimate->parent_estimate_id = $parent->id;
        $estimate->type = $parent->type;
        $estimate->overhead_bps = $parent->overhead_bps;
        $estimate->profit_bps = $parent->profit_bps;
        $estimate->tax_bps = $parent->tax_bps;
    }
}
