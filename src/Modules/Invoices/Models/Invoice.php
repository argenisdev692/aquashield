<?php

declare(strict_types=1);

namespace Modules\Invoices\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Models\Estimate;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Queries\InvoiceBuilder;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A bill for an approved estimate of a claim. Only a draft changes;
 * `Support\InvoiceWriter` is the one place its figures are written. Nothing is
 * mass assigned.
 *
 * @property int $id
 * @property string $uuid
 * @property int $claim_id
 * @property int $estimate_id the approved estimate it bills
 * @property string|null $invoice_number null only inside the creating transaction
 * @property string|null $idempotency_key the client's key for the request that created it
 * @property CarbonImmutable $invoice_date
 * @property InvoiceStatus $status
 * @property string $bill_to_name
 * @property string $bill_to_address
 * @property string|null $bill_to_phone
 * @property string|null $bill_to_email
 * @property string|null $claim_number
 * @property string|null $policy_number
 * @property string|null $insurance_company
 * @property CarbonImmutable|null $date_of_loss
 * @property string|null $type_of_loss
 * @property CarbonImmutable|null $date_received
 * @property CarbonImmutable|null $date_inspected
 * @property CarbonImmutable|null $date_entered
 * @property string|null $price_list_code
 * @property string|null $notes
 * @property int $overhead_bps
 * @property int $profit_bps
 * @property int $tax_bps
 * @property int $subtotal_minor
 * @property int $overhead_minor
 * @property int $profit_minor
 * @property int $tax_minor
 * @property int $total_minor
 * @property int $amount_paid_minor
 * @property int $balance_due_minor
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $paid_at
 * @property int $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Claim|null $claim null once the claim is deleted
 * @property-read Estimate $estimate
 * @property-read Collection<int, InvoiceItem> $items
 * @property-read User $creator
 *
 * @mixin \Eloquent
 */
#[Table('invoices')]
#[UseEloquentBuilder(InvoiceBuilder::class)]
final class Invoice extends Model
{
    /** @use HasBuilder<InvoiceBuilder<Invoice>> */
    use HasBuilder;

    use HasUuids, LogsActivity, SoftDeletes;

    /** What one PDF can print inside a request, as an estimate does. */
    public const int MAX_ITEMS = Estimate::MAX_ITEMS;

    public const int MAX_DESCRIPTION_CHARS = Estimate::MAX_DESCRIPTION_CHARS;

    /** @var array<string, int|string> mirrors the column defaults */
    protected $attributes = [
        'status' => 'draft',
        'overhead_bps' => 0,
        'profit_bps' => 0,
        'tax_bps' => 0,
        'amount_paid_minor' => 0,
    ];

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

    /** @return BelongsTo<Estimate, $this> */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class)->withTrashed();
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** The row form of `InvoiceBuilder::deletable()`. */
    public function isDeletable(): bool
    {
        return in_array($this->status, InvoiceStatus::DELETABLE, true) && $this->amount_paid_minor === 0;
    }

    /** The billed person's details and the free text stay out of the log. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'claim_id', 'estimate_id', 'invoice_number', 'invoice_date', 'status', 'overhead_bps',
                'profit_bps', 'tax_bps', 'total_minor', 'amount_paid_minor', 'balance_due_minor',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('invoice');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'claim_id' => 'integer',
            'estimate_id' => 'integer',
            'invoice_date' => 'immutable_date',
            'status' => InvoiceStatus::class,
            'date_of_loss' => 'immutable_date',
            'date_received' => 'immutable_date',
            'date_inspected' => 'immutable_date',
            'date_entered' => 'immutable_date',
            'overhead_bps' => 'integer',
            'profit_bps' => 'integer',
            'tax_bps' => 'integer',
            'subtotal_minor' => 'integer',
            'overhead_minor' => 'integer',
            'profit_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'amount_paid_minor' => 'integer',
            'balance_due_minor' => 'integer',
            'sent_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
