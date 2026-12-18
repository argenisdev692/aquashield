<?php

declare(strict_types=1);

namespace Modules\Claims\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A generated claim agreement.
 * Written by the server only; no request reaches these columns.
 *
 * @property int $user_id who filed the claim, or asked for the document
 * @property int $claim_id
 * @property string $full_pdf_path
 *
 * @mixin \Eloquent
 */
#[Table('claim_agreements')]
final class ClaimAgreement extends Model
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
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
