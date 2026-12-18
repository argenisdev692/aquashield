<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Persistence\Catalog;

use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;
use Shared\Domain\Ports\CompanyDirectory;

/**
 * The one find-or-create of a company catalogue. A module adapter only says
 * which model it owns and what that model's write contract is.
 */
abstract class CatalogCompanyDirectory implements CompanyDirectory
{
    /** @return class-string<CatalogModel> */
    abstract protected function model(): string;

    /** @return array<string, array<int, mixed>> the module's create rules */
    abstract protected function writeRules(): array;

    /** @return array<string, array<int, mixed>> */
    public function inputRules(): array
    {
        $rules = $this->writeRules();
        $name = $this->model()::nameColumn();

        $rules[$name] = array_values(array_filter(
            $rules[$name],
            static fn (mixed $rule): bool => ! $rule instanceof UniqueCatalogName,
        ));

        return $rules;
    }

    /** @return array<string, string> */
    public function options(?string $search, int $limit = 20): array
    {
        $name = $this->model()::nameColumn();

        /** @var array<string, string> $options */
        $options = $this->model()::catalogQuery()
            ->search($search)
            ->orderBy($name)
            ->limit($limit)
            ->pluck($name, 'uuid')
            ->all();

        return $options;
    }

    public function idFor(string $uuid): ?int
    {
        $id = $this->model()::catalogQuery()->where('uuid', $uuid)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function findOrCreate(array $attributes, ?int $actorId): int
    {
        $column = $this->model()::nameColumn();
        $name = (string) $attributes[$column];
        $record = $this->named($name);

        if ($record === null) {
            $class = $this->model();
            $record = new $class;
            // Server-owned: not mass assignable, never read from the payload.
            $record->setAttribute('user_id', $actorId);

            try {
                $record->saveUnique($attributes);

                return (int) $record->getKey();
            } catch (ValidationException $exception) {
                // Another request registered the name first: use its record.
                $record = $this->named($name) ?? throw $exception;
            }
        }

        if ($record->trashed()) {
            throw ValidationException::withMessages([
                $column => 'This name belongs to a deleted record. Ask an administrator to restore it.',
            ]);
        }

        return (int) $record->getKey();
    }

    private function named(string $name): ?CatalogModel
    {
        return $this->model()::catalogQuery()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereNameEquals($name)
            ->first();
    }
}
