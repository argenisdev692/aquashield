<?php

declare(strict_types=1);

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\Blog\Models\BlogCategory;
use Modules\CompanyData\Models\CompanyData;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\Property;
use Modules\DocumentTemplates\Models\DocumentTemplate;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;
use Modules\EmailData\Models\EmailData;
use Modules\EsxFiles\Models\EsxFile;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostAiGenerationEloquentModel;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;
use Modules\PublicCompanies\Models\PublicCompany;
use Modules\ServiceCategories\Models\ServiceCategory;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Certification;
use Modules\TaxDocuments\Models\W9Form;
use Modules\Users\Enums\UserStatus;
use Modules\Zones\Models\Zone;
use Shared\Domain\Enums\Role as RoleName;
use Spatie\OneTimePasswords\Models\Concerns\HasOneTimePasswords;
use Spatie\OneTimePasswords\Models\OneTimePassword;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $uuid
 * @property string $first_name
 * @property string|null $last_name
 * @property string $name
 * @property string|null $username
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property UserStatus $status
 * @property Carbon|null $invitation_sent_at
 * @property Carbon|null $activated_at
 * @property Carbon|null $suspended_at
 * @property bool $must_change_password
 * @property Carbon|null $passkey_prompt_dismissed_at
 * @property string|null $password
 * @property int $failed_login_attempts
 * @property Carbon|null $locked_until
 * @property string|null $google_id
 * @property string|null $phone
 * @property string|null $date_of_birth
 * @property string|null $address
 * @property string|null $address_2
 * @property string|null $zip_code
 * @property string|null $city
 * @property string|null $state
 * @property string|null $country
 * @property string|null $gender
 * @property string|null $profile_photo_path
 * @property float|null $latitude
 * @property float|null $longitude
 * @property bool $terms_and_conditions
 * @property int|null $registered_by_id
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property string|null $two_factor_confirmed_at
 * @property-read DatabaseNotificationCollection<int, DatabaseNotification> $notifications
 * @property-read int|null $notifications_count
 *
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereEmailVerifiedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereGoogleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereTwoFactorConfirmedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereTwoFactorRecoveryCodes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereTwoFactorSecret($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUpdatedAt($value)
 *
 * @property-read Collection<int, Permission> $permissions
 * @property-read int|null $permissions_count
 * @property-read Collection<int, Role> $roles
 * @property-read int|null $roles_count
 * @property-read Collection<int, Permission> $teams
 * @property-read int|null $teams_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User permission($permissions, bool $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User role($roles, ?string $guard = null, bool $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User team($teams, bool $without = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutPermission($permissions)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutRole($roles, ?string $guard = null)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User withoutTeam($teams)
 *
 * @property-read int|null $media_count
 * @property-read CompanyData|null $companyData
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUuid($value)
 *
 * @property-read Collection<int, OneTimePassword> $oneTimePasswords
 * @property-read int|null $one_time_passwords_count
 * @property-read Collection<int, PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 * @property-read User|null $registeredBy
 * @property-read Collection<int, User> $registeredUsers
 * @property-read int|null $registered_users_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereAddress2($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereDateOfBirth($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereFirstName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereGender($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereLastName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereLatitude($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereLongitude($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereProfilePhotoPath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereRegisteredById($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereTermsAndConditions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereUsername($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|User whereZipCode($value)
 *
 * @mixin Builder
 *
 * @method static Builder<static>|User onlyTrashed()
 * @method static Builder<static>|User whereFailedLoginAttempts($value)
 * @method static Builder<static>|User whereLockedUntil($value)
 * @method static Builder<static>|User withTrashed(bool $withTrashed = true)
 * @method static Builder<static>|User withoutTrashed()
 * @method static Builder<static>|User whereDeletedAt($value)
 *
 * @property-read Collection<int, Passkey> $passkeys
 * @property-read int|null $passkeys_count
 *
 * @method static Builder<static>|User wherePasskeyPromptDismissedAt($value)
 *
 * @property-read Collection<int, SavedView> $savedViews
 * @property-read int|null $saved_views_count
 *
 * @method static Builder<static>|User whereActivatedAt($value)
 * @method static Builder<static>|User whereInvitationSentAt($value)
 * @method static Builder<static>|User whereMustChangePassword($value)
 * @method static Builder<static>|User whereStatus($value)
 * @method static Builder<static>|User whereSuspendedAt($value)
 *
 * @property-read Collection<int, BlogCategory> $blogCategories
 * @property-read int|null $blog_categories_count
 * @property-read Collection<int, PostAiGenerationEloquentModel> $postAiGenerations
 * @property-read int|null $post_ai_generations_count
 * @property-read Collection<int, PostEloquentModel> $posts
 * @property-read int|null $posts_count
 * @property-read Collection<int, AllianceCompany> $allianceCompanies
 * @property-read int|null $alliance_companies_count
 * @property-read Collection<int, InsuranceCompany> $insuranceCompanies
 * @property-read int|null $insurance_companies_count
 * @property-read Collection<int, MortgageCompany> $mortgageCompanies
 * @property-read int|null $mortgage_companies_count
 * @property-read Collection<int, PublicCompany> $publicCompanies
 * @property-read int|null $public_companies_count
 * @property-read Collection<int, ServiceCategory> $serviceCategories
 * @property-read int|null $service_categories_count
 * @property-read Collection<int, Zone> $zones
 * @property-read int|null $zones_count
 * @property-read Collection<int, EmailData> $emailData
 * @property-read int|null $email_data_count
 * @property-read Collection<int, DocumentTemplateAlliance> $documentTemplateAlliances
 * @property-read int|null $document_template_alliances_count
 * @property-read Collection<int, DocumentTemplate> $documentTemplates
 * @property-read int|null $document_templates_count
 * @property-read Collection<int, DocumentTemplateAdjuster> $documentTemplateAdjusterUploads
 * @property-read int|null $document_template_adjuster_uploads_count
 * @property-read Collection<int, DocumentTemplateAdjuster> $ownDocumentTemplates
 * @property-read int|null $own_document_templates_count
 * @property-read TaxPayee|null $taxPayee
 * @property-read Collection<int, EsxFile> $assignedEsxFiles
 * @property-read int|null $assigned_esx_files_count
 * @property-read Collection<int, EsxFile> $uploadedEsxFiles
 * @property-read int|null $uploaded_esx_files_count
 *
 * @method static Builder<static>|User publicAdjusters()
 *
 * @property-read Collection<int, Customer> $createdCustomers
 * @property-read int|null $created_customers_count
 * @property-read Collection<int, Property> $createdProperties
 * @property-read int|null $created_properties_count
 * @property-read Collection<int, W9Form> $createdW9Forms
 * @property-read int|null $created_w9_forms_count
 * @property-read Collection<int, W9Form> $verifiedW9Forms
 * @property-read int|null $verified_w9_forms_count
 * @property-read Collection<int, W9Certification> $w9Certifications
 * @property-read int|null $w9_certifications_count
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'first_name',
    'last_name',
    'username',
    'email',
    'password',
    'status',
    'invitation_sent_at',
    'activated_at',
    'suspended_at',
    'must_change_password',
    'phone',
    'date_of_birth',
    'address',
    'address_2',
    'zip_code',
    'city',
    'state',
    'country',
    'gender',
    'profile_photo_path',
    'latitude',
    'longitude',
    'terms_and_conditions',
    'google_id',
    'uuid',
    'registered_by_id',
    'passkey_prompt_dismissed_at',
])]
#[Hidden([
    'password',
    'remember_token',
    'google_id',
    'two_factor_secret',
    'two_factor_recovery_codes',
])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasOneTimePasswords, HasRoles, HasUuids, MustVerifyEmailTrait, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * "Remember me" is off for every transport: it would restore a session the
     * idle timeout had ended. An empty name also voids cookies issued before.
     *
     * @var string
     */
    protected $rememberTokenName = '';

    /**
     * Get the columns that should receive a unique identifier.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * Send the branded password-set link.
     *
     * The signature intentionally stays untyped: the framework's
     * CanResetPassword contract declares it without a parameter type.
     *
     * @param string $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification((string) $token));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'passkey_prompt_dismissed_at' => 'datetime',
            'status' => UserStatus::class,
            'invitation_sent_at' => 'datetime',
            'activated_at' => 'datetime',
            'suspended_at' => 'datetime',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'terms_and_conditions' => 'boolean',
        ];
    }

    /**
     * Active accounts that hold the public adjuster role: the only people a
     * document may be handed to. The one definition of that rule.
     *
     * @param Builder<User> $query
     */
    #[Scope]
    protected function publicAdjusters(Builder $query): void
    {
        $query->whereHas('roles', static fn (Builder $role): Builder => $role->where('name', RoleName::PublicAdjuster->value));
    }

    /**
     * Staff lifecycle predicates.
     *
     * They live on the aggregate because every transport (Fortify, passkeys,
     * OTP, API tokens and the admin guard) asks the same question. The role
     * hierarchy is deliberately NOT here — that belongs to AccessCeiling.
     */
    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isInvited(): bool
    {
        return $this->status === UserStatus::Invited;
    }

    public function isSuspended(): bool
    {
        return $this->status === UserStatus::Suspended;
    }

    public function requiresPasswordChange(): bool
    {
        return $this->must_change_password;
    }

    /**
     * The full name is a compatibility view over the canonical first/last pair.
     *
     * Existing email templates, the audit trail and the shell header all read
     * `name`; keeping it as an accessor means those call sites do not need a
     * second name field in the database. The setter is what lets the existing
     * UserSeeder continue to seed `name` without a schema column.
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: static function (mixed $value, array $attributes): string {
                return trim(implode(' ', array_filter([
                    (string) ($attributes['first_name'] ?? ''),
                    (string) ($attributes['last_name'] ?? ''),
                ])));
            },
            set: static function (mixed $value): array {
                $parts = preg_split('/\s+/', trim((string) $value)) ?: [];
                $first = array_shift($parts) ?? '';

                return [
                    'first_name' => $first,
                    'last_name' => $parts === [] ? null : implode(' ', $parts),
                ];
            },
        );
    }

    /**
     * The singleton company profile owned by this user.
     *
     * @return HasOne<CompanyData, $this>
     */
    public function companyData(): HasOne
    {
        return $this->hasOne(CompanyData::class);
    }

    /**
     * Blog categories created by this user.
     *
     * @return HasMany<BlogCategory, $this>
     */
    public function blogCategories(): HasMany
    {
        return $this->hasMany(BlogCategory::class, 'user_id');
    }

    /**
     * Insurance companies added by this user.
     *
     * @return HasMany<InsuranceCompany, $this>
     */
    public function insuranceCompanies(): HasMany
    {
        return $this->hasMany(InsuranceCompany::class);
    }

    /**
     * Service categories added by this user.
     *
     * @return HasMany<ServiceCategory, $this>
     */
    public function serviceCategories(): HasMany
    {
        return $this->hasMany(ServiceCategory::class);
    }

    /**
     * Public companies added by this user.
     *
     * @return HasMany<PublicCompany, $this>
     */
    public function publicCompanies(): HasMany
    {
        return $this->hasMany(PublicCompany::class);
    }

    /**
     * Alliance companies added by this user.
     *
     * @return HasMany<AllianceCompany, $this>
     */
    public function allianceCompanies(): HasMany
    {
        return $this->hasMany(AllianceCompany::class);
    }

    /**
     * Mortgage companies added by this user.
     *
     * @return HasMany<MortgageCompany, $this>
     */
    public function mortgageCompanies(): HasMany
    {
        return $this->hasMany(MortgageCompany::class);
    }

    /**
     * Zones added by this user.
     *
     * @return HasMany<Zone, $this>
     */
    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class);
    }

    /**
     * Email records added by this user.
     *
     * @return HasMany<EmailData, $this>
     */
    public function emailData(): HasMany
    {
        return $this->hasMany(EmailData::class);
    }

    /**
     * Document templates whose current file this user uploaded.
     *
     * @return HasMany<DocumentTemplate, $this>
     */
    public function documentTemplates(): HasMany
    {
        return $this->hasMany(DocumentTemplate::class, 'uploaded_by');
    }

    /**
     * Alliance templates whose current file this user uploaded.
     *
     * @return HasMany<DocumentTemplateAlliance, $this>
     */
    public function documentTemplateAlliances(): HasMany
    {
        return $this->hasMany(DocumentTemplateAlliance::class, 'uploaded_by');
    }

    /**
     * Adjuster templates whose current file this user uploaded.
     *
     * @return HasMany<DocumentTemplateAdjuster, $this>
     */
    public function documentTemplateAdjusterUploads(): HasMany
    {
        return $this->hasMany(DocumentTemplateAdjuster::class, 'uploaded_by');
    }

    /**
     * Templates that belong to this public adjuster.
     *
     * @return HasMany<DocumentTemplateAdjuster, $this>
     */
    public function ownDocumentTemplates(): HasMany
    {
        return $this->hasMany(DocumentTemplateAdjuster::class, 'public_adjuster_id');
    }

    /**
     * Customers this user created. Authorship only: access to them is by permission.
     *
     * @return HasMany<Customer, $this>
     */
    public function createdCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'created_by_id');
    }

    /**
     * Properties this user created. Authorship only: access to them is by permission.
     *
     * @return HasMany<Property, $this>
     */
    public function createdProperties(): HasMany
    {
        return $this->hasMany(Property::class, 'created_by_id');
    }

    /**
     * ESX estimates this user uploaded, and so owns.
     *
     * @return HasMany<EsxFile, $this>
     */
    public function uploadedEsxFiles(): HasMany
    {
        return $this->hasMany(EsxFile::class, 'uploaded_by');
    }

    /**
     * ESX estimates shared with this public adjuster.
     *
     * @return BelongsToMany<EsxFile, $this>
     */
    public function assignedEsxFiles(): BelongsToMany
    {
        return $this->belongsToMany(EsxFile::class, 'file_assignment_esxes', 'public_adjuster_id', 'file_id')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    /**
     * Posts authored by this user.
     *
     * @return HasMany<PostEloquentModel, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(PostEloquentModel::class, 'user_id');
    }

    /**
     * AI post generations started by this user.
     *
     * @return HasMany<PostAiGenerationEloquentModel, $this>
     */
    public function postAiGenerations(): HasMany
    {
        return $this->hasMany(PostAiGenerationEloquentModel::class, 'created_by');
    }

    /**
     * Named table views owned by this user.
     *
     * @return HasMany<SavedView, $this>
     */
    public function savedViews(): HasMany
    {
        return $this->hasMany(SavedView::class);
    }

    /**
     * The authenticated user who created this account, when there was one.
     *
     * Seeded/bootstrap accounts and public self-registrations have no creator;
     * the column is nullable for exactly those two cases.
     *
     * @return BelongsTo<User, $this>
     */
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'registered_by_id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function registeredUsers(): HasMany
    {
        return $this->hasMany(self::class, 'registered_by_id');
    }

    /**
     * The W-9 record of this person, when they are paid as an individual.
     *
     * @return HasOne<TaxPayee, $this>
     */
    public function taxPayee(): HasOne
    {
        return $this->hasOne(TaxPayee::class);
    }

    /**
     * W-9 versions this user drafted.
     *
     * @return HasMany<W9Form, $this>
     */
    public function createdW9Forms(): HasMany
    {
        return $this->hasMany(W9Form::class, 'created_by');
    }

    /**
     * W-9 forms this user reviewed.
     *
     * @return HasMany<W9Form, $this>
     */
    public function verifiedW9Forms(): HasMany
    {
        return $this->hasMany(W9Form::class, 'verified_by');
    }

    /**
     * Certifications this user accepted under penalties of perjury.
     *
     * @return HasMany<W9Certification, $this>
     */
    public function w9Certifications(): HasMany
    {
        return $this->hasMany(W9Certification::class);
    }
}
