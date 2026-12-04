<?php

declare(strict_types=1);

namespace Database\Seeders\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Shared\Domain\Enums\Role as RoleName;

/**
 * Query-builder writes for the reference catalogues, which have no models yet.
 */
trait SeedsCatalogRows
{
    /**
     * Insert only the rows whose natural key is not stored yet, so a re-run never
     * overwrites an edit or brings back a soft-deleted row.
     *
     * @param list<string> $keys
     * @param list<array<string, mixed>> $rows
     */
    private function insertMissing(string $table, array $keys, array $rows): void
    {
        $now = now();

        foreach ($rows as $row) {
            if (DB::table($table)->where(Arr::only($row, $keys))->exists()) {
                continue;
            }

            DB::table($table)->insert([
                'uuid' => (string) Str::uuid7(),
                ...$row,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** The oldest SUPER_ADMIN, or null on an install without users. */
    private function ownerId(): ?int
    {
        $id = User::query()
            ->whereHas('roles', static fn (Builder $query): Builder => $query->where('name', RoleName::SuperAdmin->value))
            ->oldest('id')
            ->value('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
