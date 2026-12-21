<?php

declare(strict_types=1);

namespace Modules\Invoices\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Claims\Models\Claim;
use Modules\Claims\Queries\ClaimBuilder;
use Modules\Invoices\Data\InvoiceFilterData;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Models\Invoice;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Support\SearchPattern;

/**
 * The invoice query vocabulary: row scope, list filters, eager loads and bulk
 * writes, for the list, the export and the bulk routes.
 *
 * @template TModel of Invoice
 *
 * @extends Builder<TModel>
 */
final class InvoiceBuilder extends Builder
{
    use AuditedBulkSoftDeletes;

    private const array LIST_RELATIONS = [
        'claim:id,uuid,claim_internal_id,property_id',
        'claim.property:id,uuid,address,address_2,city,state,zip_code',
        'estimate:id,uuid,sequence',
        'creator:id,uuid,first_name,last_name',
    ];

    private const array DETAIL_RELATIONS = [...self::LIST_RELATIONS, 'items'];

    /** Column behind each sortable name of the list contract. */
    private const array SORT_COLUMNS = [
        'created_at' => 'created_at',
        'invoice_date' => 'invoice_date',
        'total' => 'total_minor',
        'balance_due' => 'balance_due_minor',
    ];

    /**
     * Invoices of live claims the actor reaches. The rule itself is the claim's
     * (`ClaimBuilder::visibleTo`), so it is defined once.
     */
    public function visibleTo(User $actor): static
    {
        return $this->whereHas('claim', static function (Builder $claim) use ($actor): void {
            /** @var ClaimBuilder<Claim> $claim */
            $claim->visibleTo($actor);
        });
    }

    /**
     * What may still be deleted: nothing the other side owes or has paid. A
     * cancelled invoice keeps what was paid on it, so it stays too. The same rule
     * as `Invoice::isDeletable()`.
     */
    public function deletable(): static
    {
        return $this->whereIn($this->qualifyColumn('status'), InvoiceStatus::DELETABLE)
            ->where($this->qualifyColumn('amount_paid_minor'), 0);
    }

    public function matching(InvoiceFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        if ($filters->status !== null) {
            $this->where($this->qualifyColumn('status'), $filters->status);
        }

        if ($filters->claim !== null) {
            $this->whereHas('claim', static fn (Builder $claim) => $claim->where('uuid', $filters->claim));
        }

        // `invoice_date` is a calendar date, so no time zone is involved.
        if ($filters->dateFrom !== null) {
            $this->whereDate($this->qualifyColumn('invoice_date'), '>=', $filters->dateFrom);
        }

        if ($filters->dateTo !== null) {
            $this->whereDate($this->qualifyColumn('invoice_date'), '<=', $filters->dateTo);
        }

        $term = trim((string) $filters->search);

        // The invoice by its number or billed name, or anything that finds its claim.
        if ($term !== '') {
            $this->where(function (Builder $any) use ($term): void {
                $any->where(fn (Builder $own) => SearchPattern::apply($own, $this->qualifyColumn('invoice_number'), $term))
                    ->orWhere(fn (Builder $own) => SearchPattern::apply($own, $this->qualifyColumn('bill_to_name'), $term))
                    ->orWhereHas('claim', static function (Builder $claim) use ($term): void {
                        /** @var ClaimBuilder<Claim> $claim */
                        $claim->search($term);
                    });
            });
        }

        return $this->sortedBy($filters->sort);
    }

    public function withListRelations(): static
    {
        return $this->with(self::LIST_RELATIONS);
    }

    public function withDetailRelations(): static
    {
        return $this->with(self::DETAIL_RELATIONS);
    }

    /** `-` prefix sorts descending. The filter DTO allowlists the name. */
    public function sortedBy(string $sort): static
    {
        $this->orderBy($this->qualifyColumn(self::SORT_COLUMNS[ltrim($sort, '-')] ?? 'created_at'), str_starts_with($sort, '-') ? 'desc' : 'asc')
            ->orderBy($this->qualifyColumn('uuid'));

        return $this;
    }
}
