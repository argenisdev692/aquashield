<?php

declare(strict_types=1);

namespace Modules\Invoices\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One billed line. Lines are replaced as a set by `Support\InvoiceWriter`; none
 * is mass assigned. A quantity of zero is an informational line.
 *
 * @property int $id
 * @property string $uuid
 * @property int $invoice_id
 * @property int $sort_order
 * @property CarbonImmutable|null $service_date
 * @property string $service_name
 * @property string|null $description
 * @property string $unit
 * @property string $quantity decimal(12,2) as a string, never a float
 * @property int $rate_minor
 * @property int $amount_minor
 * @property bool $taxable
 * @property-read Invoice $invoice
 *
 * @mixin \Eloquent
 */
#[Table('invoice_items')]
final class InvoiceItem extends Model
{
    use HasUuids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class)->withTrashed();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'sort_order' => 'integer',
            'service_date' => 'immutable_date',
            'quantity' => 'decimal:2',
            'rate_minor' => 'integer',
            'amount_minor' => 'integer',
            'taxable' => 'boolean',
        ];
    }
}
