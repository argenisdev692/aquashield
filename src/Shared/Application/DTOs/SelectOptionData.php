<?php

declare(strict_types=1);

namespace Shared\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One select option on the wire. Shared because every module's screens render
 * the same `{value, label}` shape; the values still come from the module enum.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class SelectOptionData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}

    /**
     * Options from a `value => label` map, in its order. Not named `from…`:
     * laravel-data would take that for a way to build one option.
     *
     * @param array<string, string> $map
     * @return list<self>
     */
    public static function listOf(array $map): array
    {
        return array_map(
            static fn (string $value, string $label): self => new self($value, $label),
            array_keys($map),
            array_values($map),
        );
    }
}
