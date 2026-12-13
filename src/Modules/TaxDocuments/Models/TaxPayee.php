<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Models;

use App\Models\User;
use Database\Factories\TaxPayeeFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Modules\CompanyData\Models\CompanyData;
use Modules\TaxDocuments\Data\TaxPayeeFilterData;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Enums\W9Status;
use Shared\Support\SearchPattern;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property string $uuid
 * @property PayeeKind $kind
 * @property int|null $company_data_id
 * @property int|null $user_id
 * @property string $display_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['kind', 'company_data_id', 'user_id', 'display_name'])]
final class TaxPayee extends Model
{
    /** @use HasFactory<TaxPayeeFactory> */
    use HasFactory, HasUuids, LogsActivity;

    /** @var list<string> */
    protected $hidden = ['id', 'company_data_id', 'user_id'];

    /** @return array<int, string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return HasMany<W9Form, $this> every version, history included */
    public function forms(): HasMany
    {
        return $this->hasMany(W9Form::class);
    }

    /** @return HasOne<W9Form, $this> the signed form in force */
    public function currentForm(): HasOne
    {
        return $this->hasOne(W9Form::class)->where('status', W9Status::Signed->value);
    }

    /** @return BelongsTo<CompanyData, $this> */
    public function companyData(): BelongsTo
    {
        return $this->belongsTo(CompanyData::class);
    }

    /** @return BelongsTo<User, $this> kept after the account is deleted: tax records outlive it */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        // The name of an individual is personal data and stays out of the trail.
        return LogOptions::defaults()
            ->logOnly(['kind'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('tax-documents');
    }

    /**
     * The list both transports share: part of the name and the kind.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function matching(Builder $query, TaxPayeeFilterData $filters): void
    {
        $query
            // Compared with null: "0" is a term, and PHP reads it as false.
            ->when($filters->search !== null, static fn (Builder $query) => SearchPattern::apply($query, 'display_name', (string) $filters->search))
            ->when($filters->kind, static fn (Builder $query, PayeeKind $kind) => $query->where('kind', $kind));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => PayeeKind::class];
    }

    protected static function newFactory(): TaxPayeeFactory
    {
        return TaxPayeeFactory::new();
    }

    protected static function booted(): void
    {
        // A payee is linked to the record its kind says, and to nothing else.
        self::saving(static function (self $payee): void {
            $valid = match ($payee->kind) {
                PayeeKind::Company => $payee->company_data_id !== null && $payee->user_id === null,
                PayeeKind::Individual => $payee->company_data_id === null,
                PayeeKind::Vendor => $payee->company_data_id === null && $payee->user_id === null,
            };

            if (! $valid) {
                throw new DomainException("A {$payee->kind->value} payee cannot be linked this way.");
            }
        });
    }
}
