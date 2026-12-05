<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Persistence\Catalog;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** Deleted records still hold their name: restoring one must not collide. */
final readonly class UniqueCatalogName implements ValidationRule
{
    /**
     * @param class-string<CatalogModel> $model
     * @param string|null $uuid the record being updated, excluded from the check
     */
    public function __construct(private string $model, private ?string $uuid = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $query = $this->model::catalogQuery()->withoutGlobalScope(SoftDeletingScope::class);

        if ($this->uuid !== null) {
            $query->where('uuid', '!=', $this->uuid);
        }

        if ($query->whereNameEquals((string) $value)->exists()) {
            $fail('This '.$this->model::nameLabel().' is already in use. If the record was deleted, restore it.');
        }
    }
}
