<?php

declare(strict_types=1);

namespace Modules\Customers\Exports;

use Modules\Customers\Models\Property;
use Modules\Customers\Queries\PropertyBuilder;
use Shared\Infrastructure\Export\ExportRows;
use Shared\Support\SpreadsheetCell;

/** Row to column map of the property exports. Streaming and rendering stay behind `ExportPort`. */
final readonly class PropertyExportTransformer
{
    /** @return list<string> */
    public function headers(): array
    {
        return ['Address', 'Unit', 'City', 'State', 'ZIP code', 'Country', 'Customers', 'Created at (UTC)'];
    }

    /**
     * Chunked, with the customer count loaded once per chunk. The stream stops
     * at `$limit`, so a row added after the count cannot push past the ceiling.
     *
     * @param PropertyBuilder<Property> $query
     * @return iterable<int, array<string, string|int|float>>
     */
    public function rows(PropertyBuilder $query, int $limit): iterable
    {
        /** @var Property $property */
        foreach (ExportRows::inListOrder($query->withCustomersCount(), $limit) as $property) {
            yield [
                'address' => SpreadsheetCell::sanitise($property->address),
                'address_2' => SpreadsheetCell::sanitise($property->address_2),
                'city' => SpreadsheetCell::sanitise($property->city),
                'state' => SpreadsheetCell::sanitise($property->state),
                'zip_code' => SpreadsheetCell::sanitise($property->zip_code),
                'country' => SpreadsheetCell::sanitise($property->country),
                'customers' => (int) $property->customers_count,
                'created_at' => SpreadsheetCell::sanitise($property->created_at),
            ];
        }
    }
}
