<?php

declare(strict_types=1);

namespace Modules\Claims\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The public adjuster of a claim and the document produced for them. One row is
 * active per claim. Written by the server only; no request reaches these columns.
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id who assigned the adjuster
 * @property int $claim_id
 * @property int $public_adjuster_id
 * @property string|null $full_pdf_path null until the queued job has written the file
 * @property CarbonImmutable|null $created_at
 * @property-read Claim|null $claim
 * @property-read User $adjuster
 * @property-read User $author
 *
 * @mixin \Eloquent
 */
#[Table('claim_public_adjusters')]
final class ClaimPublicAdjuster extends Model
{
    use HasUuids, SoftDeletes;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Claim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    /** @return BelongsTo<User, $this> */
    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'public_adjuster_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'claim_id' => 'integer',
            'public_adjuster_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
