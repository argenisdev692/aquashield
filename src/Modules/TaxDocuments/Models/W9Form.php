<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Models;

use App\Models\User;
use Database\Factories\W9FormFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\ValidationException;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\TinType;
use Modules\TaxDocuments\Enums\W9Status;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One version of a Form W-9. Only a draft can change or be deleted. The status,
 * signature and verification columns are not fillable: they are set on purpose,
 * never from request input.
 *
 * @property int $id
 * @property string $uuid
 * @property int $tax_payee_id
 * @property int $version
 * @property W9Status $status
 * @property string $form_revision
 * @property string|null $name
 * @property string|null $business_name
 * @property TaxClassification|null $tax_classification
 * @property string|null $llc_classification
 * @property TinType|null $tin_type
 * @property string|null $tin
 * @property bool $backup_withholding
 * @property Carbon|null $signed_at
 * @property string|null $signed_copy_path
 * @property Carbon|null $superseded_at
 * @property-read TaxPayee $payee
 */
#[Fillable([
    'name',
    'business_name',
    'tax_classification',
    'llc_classification',
    'other_classification',
    'has_foreign_partners',
    'exempt_payee_code',
    'fatca_code',
    'address',
    'address_2',
    'city',
    'state',
    'zip_code',
    'requester_name_address',
    'account_numbers',
    'tin_type',
    'tin',
    'backup_withholding',
])]
final class W9Form extends Model
{
    /** @use HasFactory<W9FormFactory> */
    use HasFactory, HasUuids, LogsActivity;

    /** The only columns that move once a form has left draft. */
    private const array CLOSED_MUTABLE = ['status', 'superseded_at', 'verified_at', 'verified_by', 'updated_at'];

    /** What a screen reads, for eager loads. */
    public const string DATA_COLUMNS = 'id,uuid,tax_payee_id,version,status,form_revision,name,business_name,'
        .'tax_classification,llc_classification,other_classification,has_foreign_partners,exempt_payee_code,'
        .'fatca_code,address,address_2,city,state,zip_code,requester_name_address,account_numbers,tin_type,tin,'
        .'backup_withholding,signed_by_name,signed_at,signed_copy_path,created_at';

    protected $table = 'w9_forms';

    /** @var list<string> */
    protected $hidden = [
        'id', 'tax_payee_id', 'tin', 'signed_copy_path', 'signed_copy_sha256', 'created_by', 'verified_by',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'form_revision' => '2024-03'];

    /** @return array<int, string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** The zone the dates of a form are written in. */
    public static function timezone(): string
    {
        return Config::string('tax-documents.timezone');
    }

    /**
     * Reads a draft again under a row lock, so nothing can sign it until the
     * write that follows is committed. Call it inside a transaction.
     */
    public static function lockDraft(int $id): self
    {
        $form = self::query()->lockForUpdate()->findOrFail($id);

        if ($form->status !== W9Status::Draft) {
            throw ValidationException::withMessages(['status' => 'This form is no longer a draft.']);
        }

        return $form;
    }

    /**
     * Identifies the content a signature would be put on. The signer is given it
     * and sends it back, so a draft edited in between is never signed unseen. The
     * number goes in as ciphertext, so the value says nothing about it.
     *
     * It reads the stored values: call it on a record read from the database.
     */
    public function contentSha256(): string
    {
        $content = [];

        foreach ([...$this->getFillable(), 'form_revision'] as $column) {
            $content[$column] = $this->getRawOriginal($column);
        }

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
    }

    /** The only form of the number meant for a screen. */
    public function maskedTin(): ?string
    {
        return $this->tin === null || $this->tin_type === null ? null : $this->tin_type->mask($this->tin);
    }

    /** @return HasOne<W9Certification, $this> only a form signed on screen has one */
    public function certification(): HasOne
    {
        return $this->hasOne(W9Certification::class, 'w9_form_id');
    }

    /** @return BelongsTo<TaxPayee, $this> */
    public function payee(): BelongsTo
    {
        return $this->belongsTo(TaxPayee::class, 'tax_payee_id');
    }

    /** @return BelongsTo<User, $this> kept after the account is deleted */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> kept after the account is deleted */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Never the number, the names or the address.
        return LogOptions::defaults()
            ->logOnly(['version', 'status', 'tax_classification', 'tin_type'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('tax-documents');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => W9Status::class,
            'tax_classification' => TaxClassification::class,
            'tin_type' => TinType::class,
            'tin' => 'encrypted',
            'has_foreign_partners' => 'boolean',
            'backup_withholding' => 'boolean',
            'signed_at' => 'datetime',
            'verified_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    protected static function newFactory(): W9FormFactory
    {
        return W9FormFactory::new();
    }

    protected static function booted(): void
    {
        self::saving(static function (self $form): void {
            if ($form->isDirty('tin') && $form->tin !== null) {
                // The message must not carry the value.
                if (preg_match('/^\d{9}$/D', $form->tin) !== 1 || $form->tin_type === null) {
                    throw new DomainException('A taxpayer number is nine digits and needs its type.');
                }
            }
        });

        self::updating(static function (self $form): void {
            $was = W9Status::from((string) $form->getRawOriginal('status'));

            if ($form->isDirty('status') && ! $was->canBecome($form->status)) {
                throw new DomainException("A {$was->value} W-9 cannot become {$form->status->value}.");
            }

            if ($was !== W9Status::Draft && array_diff(array_keys($form->getDirty()), self::CLOSED_MUTABLE) !== []) {
                throw new DomainException("A {$was->value} W-9 cannot be changed; create a new version.");
            }
        });

        self::deleting(static function (self $form): void {
            if ($form->status !== W9Status::Draft) {
                throw new DomainException('Only a draft W-9 can be deleted.');
            }
        });
    }
}
