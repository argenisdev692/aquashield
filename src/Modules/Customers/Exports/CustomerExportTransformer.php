<?php

declare(strict_types=1);

namespace Modules\Customers\Exports;

use Modules\Customers\Models\Customer;
use Modules\Customers\Queries\CustomerBuilder;
use Shared\Support\PhoneFormatter;
use Shared\Support\SpreadsheetCell;

/** Row to column map of the customer exports. Streaming and rendering stay behind `ExportPort`. */
final readonly class CustomerExportTransformer
{
    private const int CHUNK = 500;

    /** @return list<string> */
    public function headers(): array
    {
        return ['First name', 'Last name', 'E-mail', 'Cell phone', 'Home phone', 'Occupation', 'Properties', 'Created at'];
    }

    /**
     * Chunked, with the property count loaded once per chunk. The stream stops
     * at `$limit`, so a row added after the count cannot push past the ceiling.
     *
     * @param CustomerBuilder<Customer> $query
     * @return iterable<int, array<string, string|int|float>>
     */
    public function rows(CustomerBuilder $query, int $limit): iterable
    {
        $written = 0;

        /** @var Customer $customer */
        foreach ($query->withPropertiesCount()->lazy(self::CHUNK) as $customer) {
            if ($written++ >= $limit) {
                return;
            }

            yield [
                'first_name' => SpreadsheetCell::sanitise($customer->first_name),
                'last_name' => SpreadsheetCell::sanitise($customer->last_name),
                'email' => SpreadsheetCell::sanitise($customer->email),
                'cell_phone' => SpreadsheetCell::sanitise(PhoneFormatter::national($customer->cell_phone, '')),
                'home_phone' => SpreadsheetCell::sanitise(PhoneFormatter::national($customer->home_phone, '')),
                'occupation' => SpreadsheetCell::sanitise($customer->occupation),
                'properties' => (int) $customer->properties_count,
                'created_at' => SpreadsheetCell::sanitise($customer->created_at),
            ];
        }
    }
}
