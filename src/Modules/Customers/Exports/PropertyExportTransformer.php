<?php

declare(strict_types=1);

namespace Modules\Customers\Exports;

use Modules\Customers\Models\Property;
use Modules\Customers\Queries\PropertyBuilder;
use Shared\Support\SpreadsheetCell;

/** Row to column map of the property exports. Streaming and rendering stay behind `ExportPort`. */
final readonly class PropertyExportTransformer
{
    private const int CHUNK = 500;

    /** @return list<string> */
    public function headers(): array
    {
        return ['Address', 'Unit', 'City', 'State', 'Postal code', 'Country', 'Customers', 'Created at'];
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
        $written = 0;

        /** @var Property $property */
        foreach ($query->withCustomersCount()->lazy(self::CHUNK) as $property) {
            if ($written++ >= $limit) {
                return;
            }

            yield [
                'address' => SpreadsheetCell::sanitise($property->address),
                'address_2' => SpreadsheetCell::sanitise($property->address_2),
                'city' => SpreadsheetCell::sanitise($property->city),
                'state' => SpreadsheetCell::sanitise($property->state),
                'postal_code' => SpreadsheetCell::sanitise($property->postal_code),
                'country' => SpreadsheetCell::sanitise($property->country),
                'customers' => (int) $property->customers_count,
                'created_at' => SpreadsheetCell::sanitise($property->created_at),
            ];
        }
    }
}
