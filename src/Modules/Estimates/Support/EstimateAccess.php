<?php

declare(strict_types=1);

namespace Modules\Estimates\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Estimates\Models\Estimate;
use Shared\Domain\Ports\ClaimDirectory;

/** One estimate, reached through the claim's own row rule. */
final readonly class EstimateAccess
{
    public function __construct(private ClaimDirectory $claims) {}

    /**
     * @throws ModelNotFoundException<Estimate> unknown estimate, or its claim is deleted
     * @throws AuthorizationException the claim is someone else's
     */
    public function find(User $actor, string $uuid, bool $withTrashed = false): Estimate
    {
        $query = Estimate::query()->with('claim:id,uuid')->where('uuid', $uuid);

        if ($withTrashed) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        $estimate = $query->firstOrFail();

        if ($estimate->claim === null) {
            throw (new ModelNotFoundException)->setModel(Estimate::class);
        }

        $this->claims->reach($actor->id, $estimate->claim->uuid);

        return $estimate;
    }
}
