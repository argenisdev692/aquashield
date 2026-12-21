<?php

declare(strict_types=1);

namespace Modules\Estimates\Data;

use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\EstimateTotals;
use Modules\Estimates\Support\Hundredths;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One estimate with its lines and every figure of its totals. */
#[MapOutputName(SnakeCaseMapper::class)]
final class EstimateDetailData extends Data
{
    /** @param list<EstimateItemData> $items */
    public function __construct(
        public EstimateData $summary,
        public ?string $notes,
        public ?int $scopeSheetRevision,
        public string $overheadPercent,
        public string $profitPercent,
        public string $taxPercent,
        public string $subtotal,
        public string $overhead,
        public string $profit,
        public string $tax,
        public string $total,
        public string $depreciation,
        public string $actualCashValue,
        public string $deductible,
        public string $net,
        public ?string $sentAt,
        public ?string $decidedAt,
        public ?string $decidedBy,
        public array $items,
    ) {}

    /** @param Estimate $estimate with the builder's detail relations */
    public static function fromModel(Estimate $estimate): self
    {
        $summary = EstimateData::fromModel($estimate);
        $decider = $estimate->decider;

        return new self(
            summary: $summary,
            notes: $estimate->notes,
            scopeSheetRevision: $estimate->scope_sheet_revision,
            overheadPercent: Hundredths::toDecimal($estimate->overhead_bps),
            profitPercent: Hundredths::toDecimal($estimate->profit_bps),
            taxPercent: Hundredths::toDecimal($estimate->tax_bps),
            subtotal: Hundredths::toDecimal($estimate->subtotal_minor),
            overhead: Hundredths::toDecimal($estimate->overhead_minor),
            profit: Hundredths::toDecimal($estimate->profit_minor),
            tax: Hundredths::toDecimal($estimate->tax_minor),
            total: $summary->total,
            depreciation: Hundredths::toDecimal($estimate->depreciation_minor),
            actualCashValue: Hundredths::toDecimal(EstimateTotals::actualCashValue($estimate->total_minor, $estimate->depreciation_minor)),
            deductible: Hundredths::toDecimal($estimate->deductible_minor),
            net: $summary->net,
            sentAt: $estimate->sent_at?->toIso8601String(),
            decidedAt: $estimate->decided_at?->toIso8601String(),
            decidedBy: $decider === null ? null : trim($decider->first_name.' '.$decider->last_name),
            items: array_values($estimate->items->map(EstimateItemData::fromModel(...))->all()),
        );
    }
}
