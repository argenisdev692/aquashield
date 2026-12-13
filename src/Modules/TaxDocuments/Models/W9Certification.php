<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Models;

use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The record of one signer accepting the certification of one form: who, when,
 * from where, and the exact wording and files involved. It is written once.
 *
 * @property int $id
 * @property string $uuid
 * @property int $w9_form_id
 * @property int $user_id
 * @property string $signer_name
 * @property string $wording
 * @property string $wording_sha256
 * @property string $template_sha256
 * @property string $document_sha256
 * @property bool $item_2_struck
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $accepted_at
 */
#[Fillable([
    'w9_form_id',
    'user_id',
    'signer_name',
    'wording',
    'wording_sha256',
    'template_sha256',
    'document_sha256',
    'item_2_struck',
    'ip_address',
    'user_agent',
    'accepted_at',
])]
final class W9Certification extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'w9_certifications';

    /** @var list<string> */
    protected $hidden = ['id', 'w9_form_id', 'user_id', 'signer_name', 'ip_address', 'user_agent'];

    /** @return array<int, string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<W9Form, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(W9Form::class, 'w9_form_id');
    }

    /** @return BelongsTo<User, $this> kept after the account is deleted */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['item_2_struck' => 'boolean', 'accepted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        $refuse = static function (): never {
            throw new DomainException('A certification record cannot be changed or deleted.');
        };

        self::updating($refuse);
        self::deleting($refuse);
    }
}
