<?php

declare(strict_types=1);

namespace Modules\Claims\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection as SupportCollection;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Modules\Claims\Queries\ClaimBuilder;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\CompanyData\Models\CompanyData;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\Property;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Modules\PublicCompanies\Models\PublicCompany;
use Modules\TypeDamages\Models\TypeDamage;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An insurance claim on a property. Foreign keys are assigned by
 * `Actions\SaveClaimAction`, never mass assigned from a request.
 *
 * @property int $id
 * @property string $uuid
 * @property int $property_id
 * @property int|null $customer_id the claimant; null only on rows from before the column
 * @property int $type_damage_id
 * @property int $claim_status_id
 * @property int $user_id_ref_by the staff member the claim belongs to
 * @property int|null $insurance_company_id
 * @property int|null $public_company_id
 * @property int|null $mortgage_company_id
 * @property int|null $company_data_id
 * @property string|null $signature_path
 * @property string|null $claim_number
 * @property string $claim_internal_id
 * @property string $policy_number
 * @property CarbonImmutable|null $date_of_loss
 * @property string|null $description_of_loss
 * @property int|null $number_of_floors
 * @property CarbonImmutable|null $claim_date
 * @property CarbonImmutable|null $work_date
 * @property string|null $damage_description
 * @property string|null $scope_of_work
 * @property bool|null $customer_reviewed
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Property $property
 * @property-read Customer|null $customer
 * @property-read TypeDamage $typeDamage
 * @property-read ClaimStatus $claimStatus
 * @property-read User $referrer
 * @property-read InsuranceCompany|null $insuranceCompany
 * @property-read PublicCompany|null $publicCompany
 * @property-read MortgageCompany|null $mortgageCompany
 * @property-read Collection<int, CauseOfLoss> $causesOfLoss
 * @property-read Collection<int, ClaimAlliance> $alliances
 *
 * @mixin \Eloquent
 */
#[Table('claims')]
#[Fillable([
    'claim_number', 'claim_internal_id', 'policy_number', 'date_of_loss', 'description_of_loss',
    'number_of_floors', 'claim_date', 'work_date', 'damage_description', 'scope_of_work', 'customer_reviewed',
])]
#[UseEloquentBuilder(ClaimBuilder::class)]
final class Claim extends Model
{
    /** @use HasBuilder<ClaimBuilder<Claim>> */
    use HasBuilder;

    /** @use HasFactory<ClaimFactory> */
    use HasFactory;

    use HasUuids, LogsActivity, SoftDeletes;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * The claimant first, then the other customers of the property by role.
     *
     * @return SupportCollection<int, Customer>
     */
    public function contacts(): SupportCollection
    {
        $others = $this->property->customers
            ->reject(fn (Customer $customer): bool => $customer->id === $this->customer_id)
            ->sortBy(static fn (Customer $customer): array => [
                array_search($customer->pivot->role, PropertyRole::cases(), true),
                $customer->id,
            ]);

        return collect([$this->customer])
            ->filter(static fn (?Customer $customer): bool => $customer !== null && ! $customer->trashed())
            ->concat($others)
            ->values();
    }

    /*
     * A claim outlives the records it names, so every parent is read with its
     * soft-deleted rows.
     */

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class)->withTrashed();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return BelongsTo<TypeDamage, $this> */
    public function typeDamage(): BelongsTo
    {
        return $this->belongsTo(TypeDamage::class)->withTrashed();
    }

    /** @return BelongsTo<ClaimStatus, $this> */
    public function claimStatus(): BelongsTo
    {
        return $this->belongsTo(ClaimStatus::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id_ref_by')->withTrashed();
    }

    /** @return BelongsTo<InsuranceCompany, $this> */
    public function insuranceCompany(): BelongsTo
    {
        return $this->belongsTo(InsuranceCompany::class)->withTrashed();
    }

    /** @return BelongsTo<PublicCompany, $this> */
    public function publicCompany(): BelongsTo
    {
        return $this->belongsTo(PublicCompany::class)->withTrashed();
    }

    /** @return BelongsTo<MortgageCompany, $this> */
    public function mortgageCompany(): BelongsTo
    {
        return $this->belongsTo(MortgageCompany::class)->withTrashed();
    }

    /** @return BelongsTo<CompanyData, $this> */
    public function companyData(): BelongsTo
    {
        return $this->belongsTo(CompanyData::class);
    }

    /** @return BelongsToMany<CauseOfLoss, $this> */
    public function causesOfLoss(): BelongsToMany
    {
        return $this->belongsToMany(CauseOfLoss::class, 'claim_cause_of_loss')->withTimestamps()->withTrashed();
    }

    /** @return HasMany<ClaimAlliance, $this> */
    public function alliances(): HasMany
    {
        return $this->hasMany(ClaimAlliance::class);
    }

    /** @return HasMany<ClaimCustomerSignature, $this> */
    public function customerSignatures(): HasMany
    {
        return $this->hasMany(ClaimCustomerSignature::class);
    }

    /** @return HasMany<DocusignClaim, $this> */
    public function docusignEnvelopes(): HasMany
    {
        return $this->hasMany(DocusignClaim::class);
    }

    /** @return HasMany<ClaimPublicAdjuster, $this> */
    public function publicAdjusters(): HasMany
    {
        return $this->hasMany(ClaimPublicAdjuster::class);
    }

    /** @return HasMany<ClaimAgreement, $this> */
    public function agreements(): HasMany
    {
        return $this->hasMany(ClaimAgreement::class);
    }

    /** @return HasMany<ClaimAgreementFull, $this> */
    public function fullAgreements(): HasMany
    {
        return $this->hasMany(ClaimAgreementFull::class);
    }

    /** @return HasMany<ClaimAgreementAlliance, $this> */
    public function allianceAgreements(): HasMany
    {
        return $this->hasMany(ClaimAgreementAlliance::class);
    }

    /**
     * An allowlist without personal data: the policy and claim numbers, the
     * free-text descriptions and the signature path stay out. `updated_at` is
     * listed so an edit to one of them still leaves an entry.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'claim_internal_id', 'property_id', 'customer_id', 'type_damage_id', 'claim_status_id',
                'user_id_ref_by', 'insurance_company_id', 'public_company_id', 'mortgage_company_id',
                'date_of_loss', 'claim_date', 'work_date', 'number_of_floors', 'customer_reviewed',
                'updated_at', 'deleted_at',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('claim');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'customer_id' => 'integer',
            'type_damage_id' => 'integer',
            'claim_status_id' => 'integer',
            'user_id_ref_by' => 'integer',
            'insurance_company_id' => 'integer',
            'public_company_id' => 'integer',
            'mortgage_company_id' => 'integer',
            'company_data_id' => 'integer',
            'number_of_floors' => 'integer',
            'customer_reviewed' => 'boolean',
            'date_of_loss' => 'immutable_date',
            'claim_date' => 'immutable_date',
            'work_date' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): ClaimFactory
    {
        return ClaimFactory::new();
    }
}
