<?php

declare(strict_types=1);

namespace Modules\Customers\Models;

use App\Models\User;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Customers\Queries\PropertyBuilder;
use Modules\Customers\Support\RedactedAudit;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A building a claim is filed against. It always has at least one active owner
 * (`Support\PropertyOwnershipRule`).
 *
 * @property int $id
 * @property string $uuid
 * @property string $address
 * @property string|null $address_2
 * @property string|null $city
 * @property string|null $state
 * @property string|null $zip_code
 * @property string $country ISO 3166-1 alpha-2, upper-case
 * @property string|null $latitude decimal(10,7) as a string, never a float
 * @property string|null $longitude decimal(10,7) as a string, never a float
 * @property int|null $created_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read int|null $customers_count
 * @property-read CustomerProperty $pivot only when the property was loaded through `Customer::properties()`
 *
 * @mixin \Eloquent
 */
#[Table('properties')]
#[Fillable(['address', 'address_2', 'city', 'state', 'zip_code', 'country', 'latitude', 'longitude'])]
#[UseEloquentBuilder(PropertyBuilder::class)]
final class Property extends Model
{
    /** @use HasBuilder<PropertyBuilder<Property>> */
    use HasBuilder;

    /** @use HasFactory<PropertyFactory> */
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

    /** One readable line: street, unit, city, state and ZIP code. */
    public function addressLine(): string
    {
        return implode(', ', array_filter(
            [$this->address, $this->address_2, $this->city, trim($this->state.' '.$this->zip_code)],
            static fn (?string $part): bool => $part !== null && $part !== '',
        ));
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
     * Active customers only: the soft-delete scope of `Customer` applies.
     *
     * @return BelongsToMany<Customer, $this, CustomerProperty, 'pivot'>
     */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_properties')
            ->using(CustomerProperty::class)
            ->withPivot('uuid', 'role');
    }

    /** @return HasMany<CustomerProperty, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(CustomerProperty::class);
    }

    /**
     * A home address tied to a person is personal data: the audit entry keeps
     * which fields changed, who changed them and when, never the address itself.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['address', 'address_2', 'city', 'state', 'zip_code', 'country', 'latitude', 'longitude'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('property');
    }

    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        RedactedAudit::apply($activity);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_by_id' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): PropertyFactory
    {
        return PropertyFactory::new();
    }
}
