<?php

declare(strict_types=1);

namespace Modules\Customers\Models;

use Database\Factories\CustomerPropertyFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Modules\Customers\Enums\PropertyRole;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One customer on one property, with a role. A real model rather than a bare
 * pivot row so a role change is audited and the row has its own uuid.
 * Written only by the ownership actions: they hold the lock that keeps a
 * property from losing its last owner.
 *
 * @property int $id
 * @property string $uuid
 * @property int $customer_id
 * @property int $property_id
 * @property PropertyRole $role
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Customer $customer
 * @property-read Property $property
 *
 * @mixin \Eloquent
 */
final class CustomerProperty extends Pivot
{
    /** @use HasFactory<CustomerPropertyFactory> */
    use HasFactory;

    use HasUuids, LogsActivity;

    public $incrementing = true;

    protected $table = 'customer_properties';

    /**
     * `Pivot` ships with `$guarded = []`, which would open every column.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    /** @var list<string> */
    protected $hidden = ['id', 'customer_id', 'property_id'];

    /**
     * The only way a link is created. The columns are assigned one by one: the
     * model is totally guarded, so a request can never reach them.
     */
    public static function link(int $customerId, int $propertyId, PropertyRole $role): self
    {
        $link = new self;
        $link->customer_id = $customerId;
        $link->property_id = $propertyId;
        $link->role = $role;
        $link->save();

        return $link;
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** A role is not personal data, so it is the one attribute this log keeps. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['role'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('customer_property');
    }

    /**
     * Says which customer and which property the entry is about. The link row
     * is hard-deleted when a customer comes off a property, after which its own
     * id points at nothing, so the public uuids travel with the entry. They
     * identify records; the name, e-mail and address stay out.
     */
    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        $activity->properties = collect([
            'customer_uuid' => Customer::query()->withTrashed()->whereKey($this->customer_id)->value('uuid'),
            'property_uuid' => Property::query()->withTrashed()->whereKey($this->property_id)->value('uuid'),
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'property_id' => 'integer',
            'role' => PropertyRole::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): CustomerPropertyFactory
    {
        return CustomerPropertyFactory::new();
    }
}
