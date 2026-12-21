<?php

declare(strict_types=1);

namespace Modules\Estimates\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Estimates\Enums\EstimateType;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Models\EstimateItem;
use Modules\Products\Models\Product;
use Shared\Domain\Ports\AuditPort;

/**
 * The one writer of an estimate's header, lines and totals, for create and
 * update. The caller holds the transaction and the row lock.
 */
final readonly class EstimateWriter
{
    /** Largest line, in cents: it keeps every sum and rate inside 64 bits. */
    private const int MAX_LINE = 9_999_999_999;

    public function __construct(private AuditPort $audit) {}

    /**
     * A header field that is absent keeps its value; the lines are always replaced.
     *
     * @param array<string, mixed> $input validated by `EstimateValidation`
     *
     * @throws ValidationException
     */
    public function write(Estimate $estimate, array $input): void
    {
        $isSupplement = $estimate->parent_estimate_id !== null;

        // A supplement is the same kind of work as the estimate it adds to.
        if (! $isSupplement && is_string($input['type'] ?? null)) {
            $estimate->type = EstimateType::from($input['type']);
        }

        if (array_key_exists('notes', $input)) {
            $estimate->notes = is_string($input['notes']) ? $input['notes'] : null;
        }

        foreach (['overhead', 'profit', 'tax'] as $rate) {
            if (array_key_exists($rate.'_percent', $input)) {
                $estimate->{$rate.'_bps'} = Hundredths::fromInput($input[$rate.'_percent']);
            }
        }

        if (array_key_exists('deductible', $input)) {
            $estimate->deductible_minor = Hundredths::fromInput($input['deductible']);
        }

        if ($isSupplement && $estimate->deductible_minor > 0) {
            throw ValidationException::withMessages([
                'deductible' => 'The deductible is taken once, on the original estimate.',
            ]);
        }

        /** @var list<array<string, mixed>> $items */
        $items = $input['items'] ?? [];
        $lines = $this->lines($items);
        $totals = EstimateTotals::of($lines, $estimate->overhead_bps, $estimate->profit_bps, $estimate->tax_bps);

        $estimate->subtotal_minor = $totals->subtotal;
        $estimate->overhead_minor = $totals->overhead;
        $estimate->profit_minor = $totals->profit;
        $estimate->tax_minor = $totals->tax;
        $estimate->total_minor = $totals->total;
        $estimate->depreciation_minor = $totals->depreciation;
        // Lines alone leave the row unchanged; the stale-edit check reads this.
        $estimate->updated_at = now()->toImmutable();
        $estimate->save();

        $estimate->items()->delete();
        $now = now();

        if ($lines !== []) {
            EstimateItem::query()->insert(array_map(static fn (array $line): array => [
                ...$line,
                'uuid' => (string) Str::uuid7(),
                'estimate_id' => $estimate->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $lines));
        }

        // The model log misses a change that leaves every total as it was.
        $this->audit->log('estimate.lines_saved', $estimate, ['lines' => count($lines)], null, 'estimate');
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{product_id: int|null, position: int, section: string|null, name: string, description: string|null, unit: string, quantity: string, unit_price_minor: int, amount_minor: int, depreciation_minor: int, taxable: bool}>
     *
     * @throws ValidationException
     */
    private function lines(array $items): array
    {
        $uuids = array_values(array_unique(array_filter(array_column($items, 'product_uuid'), is_string(...))));
        // One query for every product named, deleted ones included: the line keeps its own copy.
        $products = $uuids === [] ? [] : Product::query()->withTrashed()->whereIn('uuid', $uuids)->pluck('id', 'uuid')->all();
        $lines = [];

        foreach ($items as $index => $item) {
            $productUuid = is_string($item['product_uuid'] ?? null) ? $item['product_uuid'] : null;

            if ($productUuid !== null && ! isset($products[$productUuid])) {
                throw ValidationException::withMessages(["items.{$index}.product_uuid" => 'This product does not exist.']);
            }

            $quantity = Hundredths::fromInput($item['quantity']);
            $unitPrice = Hundredths::fromInput($item['unit_price']);
            $amount = EstimateTotals::lineAmount($quantity, $unitPrice);
            $depreciation = Hundredths::fromInput($item['depreciation'] ?? 0);

            if ($amount > self::MAX_LINE) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => 'This line is over 99,999,999.99.']);
            }

            if ($depreciation > $amount) {
                throw ValidationException::withMessages(["items.{$index}.depreciation" => 'Depreciation cannot exceed the line amount.']);
            }

            $lines[] = [
                'product_id' => $productUuid === null ? null : (int) $products[$productUuid],
                'position' => $index + 1,
                'section' => is_string($item['section'] ?? null) ? $item['section'] : null,
                'name' => (string) $item['name'],
                'description' => is_string($item['description'] ?? null) ? $item['description'] : null,
                'unit' => (string) $item['unit'],
                'quantity' => Hundredths::toDecimal($quantity),
                'unit_price_minor' => $unitPrice,
                'amount_minor' => $amount,
                'depreciation_minor' => $depreciation,
                'taxable' => (bool) ($item['taxable'] ?? false),
            ];
        }

        return $lines;
    }
}
