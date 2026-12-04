<?php

declare(strict_types=1);

namespace Modules\TypeDamages\Data;

use Shared\Application\DTOs\CatalogFilterData;

final class TypeDamageFilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['type_damage_name', 'severity', 'created_at', 'updated_at'];
    }
}
