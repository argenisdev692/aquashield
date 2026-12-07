<?php

declare(strict_types=1);

namespace Modules\Portfolios\Support;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;

/**
 * A title is unique within its service category, case-insensitively. Deleted
 * records still hold their title: restoring one must not collide. The unique
 * index settles two simultaneous writes; this rule gives the usual message first.
 */
final class UniqueProjectTypeTitle implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @param string|null $uuid the record being updated, excluded from the check */
    public function __construct(private readonly ?string $uuid = null) {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $categoryId = $this->categoryId();

        // A missing or unknown category is reported by its own rule.
        if ($categoryId === null) {
            return;
        }

        $query = ProjectType::query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('service_category_id', $categoryId)
            ->whereRaw(
                'lower('.ProjectType::query()->getQuery()->getGrammar()->wrap('title').') = ?',
                [mb_strtolower((string) $value)],
            );

        if ($this->uuid !== null) {
            $query->where('uuid', '!=', $this->uuid);
        }

        if ($query->exists()) {
            $fail('This title is already in use in this service category. If the record was deleted, restore it.');
        }
    }

    /** The category being written, or on a partial update the one the record already has. */
    private function categoryId(): ?int
    {
        $categoryUuid = $this->data['service_category_uuid'] ?? null;

        if (is_string($categoryUuid)) {
            $id = ServiceCategory::query()->where('uuid', $categoryUuid)->value('id');
        } elseif ($this->uuid !== null) {
            $id = ProjectType::query()
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->where('uuid', $this->uuid)
                ->value('service_category_id');
        } else {
            $id = null;
        }

        return $id === null ? null : (int) $id;
    }
}
