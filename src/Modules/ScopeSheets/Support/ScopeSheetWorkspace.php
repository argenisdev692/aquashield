<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Modules\ScopeSheets\Models\ScopeSheet;
use Shared\Domain\Ports\ClaimDirectory;
use Shared\Domain\ValueObjects\ClaimHeading;

/**
 * The one door to a scope sheet: first the claim's row rule, then the sheet.
 * Every change locks the sheet, so caps and positions hold under concurrent
 * requests, and raises `revision`, so an older PDF shows as out of date.
 */
final readonly class ScopeSheetWorkspace
{
    public function __construct(private ClaimDirectory $claims) {}

    /** 404 for an unknown or deleted claim, 403 for one that is not the actor's. */
    public function claim(User $actor, string $claimUuid): ClaimHeading
    {
        return $this->claims->reach($actor->id, $claimUuid);
    }

    public function find(User $actor, string $claimUuid): ScopeSheet
    {
        return ScopeSheet::query()->where('claim_id', $this->claim($actor, $claimUuid)->id)->firstOrFail();
    }

    /** @param Closure(ScopeSheet): void $change */
    public function change(User $actor, string $claimUuid, Closure $change): ScopeSheet
    {
        $claimId = $this->claim($actor, $claimUuid)->id;

        return DB::transaction(static function () use ($claimId, $change): ScopeSheet {
            $sheet = ScopeSheet::query()->where('claim_id', $claimId)->lockForUpdate()->firstOrFail();
            $change($sheet);
            $sheet->revision++;
            $sheet->save();

            return $sheet;
        });
    }
}
