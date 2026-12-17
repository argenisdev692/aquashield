<?php

declare(strict_types=1);

namespace Modules\Customers\Models;

use App\Models\User;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Customers\Queries\CustomerBuilder;
use Modules\Customers\Support\CustomerValidation;
use Modules\Customers\Support\RedactedAudit;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Application\Rules\PersonName;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A person who owns, co-owns or signs for a property.
 *
 * Names, e-mail and phones are personal data: they are never written to the
 * audit log (see `getActivitylogOptions`).
 *
 * @property int $id
 * @property string $uuid
 * @property string $first_name
 * @property string|null $last_name
 * @property string $email stored lower-case; unique among active customers
 * @property string|null $cell_phone E.164
 * @property string|null $home_phone E.164
 * @property string|null $occupation
 * @property int|null $created_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read int|null $properties_count
 * @property-read CustomerProperty $pivot only when the customer was loaded through `Property::customers()`
 *
 * @mixin \Eloquent
 */
#[Table('customers')]
#[Fillable(['first_name', 'last_name', 'email', 'cell_phone', 'home_phone', 'occupation'])]
#[UseEloquentBuilder(CustomerBuilder::class)]
final class Customer extends Model
{
    /** @use HasBuilder<CustomerBuilder<Customer>> */
    use HasBuilder;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    use HasUuids, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $hidden = ['id', 'created_by_id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
    }

    /**
     * Active customers matching a typed term, for a picker. Capped per call.
     *
     * Contact data is the customer file's own right: with `$withContact` false
     * (the default) the label is the name alone and the search reads names
     * only, so a user who may pick a customer for a property but not read the
     * customer cannot learn or probe an e-mail or a phone through this method.
     *
     * @param bool $withContact include and search the e-mail, the occupation and the phones
     * @return list<SelectOptionData>
     */
    public static function options(?string $term = null, bool $withContact = false, int $limit = 20): array
    {
        $query = self::query();
        $withContact ? $query->search($term) : $query->searchName($term);

        return array_values($query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('uuid')
            ->limit($limit)
            ->get($withContact ? ['uuid', 'first_name', 'last_name', 'email'] : ['uuid', 'first_name', 'last_name'])
            ->map(static fn (self $customer): SelectOptionData => new SelectOptionData(
                $customer->uuid,
                $withContact ? $customer->fullName().' — '.$customer->email : $customer->fullName(),
            ))
            ->all());
    }

    /**
     * Server-assigned from the signed-in user, never mass assigned.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * Active properties only: the soft-delete scope of `Property` applies.
     *
     * @return BelongsToMany<Property, $this, CustomerProperty, 'pivot'>
     */
    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'customer_properties')
            ->using(CustomerProperty::class)
            ->withPivot('uuid', 'role');
    }

    /** @return HasMany<CustomerProperty, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(CustomerProperty::class);
    }

    /**
     * The audit entry says who changed which customer, when and which fields.
     * Every column of a customer is personal data, so `beforeActivityLogged`
     * keeps the field names and drops the values.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['first_name', 'last_name', 'email', 'cell_phone', 'home_phone', 'occupation'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('customer');
    }

    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        RedactedAudit::apply($activity);
    }

    /*
     * Writes are capitalized by `CustomerValidation::normalize`. These read-side
     * accessors cover rows stored before that, without rewriting them.
     */

    /** @return Attribute<string, never> */
    protected function firstName(): Attribute
    {
        return Attribute::get(static fn (string $value): string => PersonName::normalize($value));
    }

    /** @return Attribute<string|null, never> */
    protected function lastName(): Attribute
    {
        return Attribute::get(static fn (?string $value): ?string => $value === null ? null : PersonName::normalize($value));
    }

    /** @return Attribute<string|null, never> */
    protected function occupation(): Attribute
    {
        return Attribute::get(static fn (?string $value): ?string => $value === null ? null : CustomerValidation::capitalizeWords($value));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_by_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }
}
