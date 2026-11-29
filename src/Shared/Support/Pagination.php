<?php

declare(strict_types=1);

namespace Shared\Support;

/**
 * Pagination limits shared by list endpoints and their filter DTOs.
 *
 * The page ceiling prevents a public request from producing an unbounded SQL
 * OFFSET and a new cache key per page number.
 */
final class Pagination
{
    public const int DEFAULT_PER_PAGE = 15;

    public const int MAX_PER_PAGE = 100;

    public const int MAX_PAGE = 10000;
}
