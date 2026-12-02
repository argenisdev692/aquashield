<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property string $uuid
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $phone
 * @property string $subject
 * @property string $message
 * @property bool $sms_consent
 * @property Carbon|null $sms_consent_at
 * @property string|null $sms_consent_ip
 * @property string|null $sms_consent_user_agent
 * @property string|null $sms_consent_source
 * @property string|null $consent_text_version
 * @property bool $readed
 * @property bool $is_spam
 * @property int $spam_score
 * @property array<int, string>|null $spam_reasons
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 *
 * @mixin \Eloquent
 */
#[Table('contact_supports')]
#[Fillable([
    'first_name',
    'last_name',
    'email',
    'phone',
    'subject',
    'message',
    'sms_consent',
])]
final class ContactSupport extends Model
{
    use HasUuids, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $hidden = ['id', 'sms_consent_ip', 'sms_consent_user_agent'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sms_consent' => 'boolean',
            'sms_consent_at' => 'immutable_datetime',
            'readed' => 'boolean',
            'is_spam' => 'boolean',
            'spam_score' => 'integer',
            'spam_reasons' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * Audit only the triage flags. Guest-submitted PII is deliberately NOT
     * logged.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['readed', 'is_spam', 'spam_score', 'spam_reasons'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('contact_support');
    }
}
