<?php

declare(strict_types=1);

namespace Modules\Claims\Queries;

use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * A reference list of the claim screens: active records, by name. These lists
 * are short and shown whole, whether the page sends them or a picker asks.
 */
final readonly class CatalogOptionsQuery
{
    private const int LIMIT = 100;

    /**
     * @param class-string<CatalogModel> $model
     * @return array<string, string> name by uuid
     */
    public function options(string $model, ?string $search = null): array
    {
        $name = $model::nameColumn();

        /** @var array<string, string> $options */
        $options = $model::catalogQuery()->search($search)->orderBy($name)->limit(self::LIMIT)->pluck($name, 'uuid')->all();

        return $options;
    }
}
