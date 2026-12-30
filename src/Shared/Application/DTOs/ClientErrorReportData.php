<?php

declare(strict_types=1);

namespace Shared\Application\DTOs;

use Shared\Domain\Enums\ClientErrorKind;
use Spatie\LaravelData\Data;

/**
 * What a browser may say about its own failure. There is deliberately no field
 * for a message or a stack: both can quote what the user typed. Each string is
 * limited to the shape of an identifier, so the report cannot carry free text.
 */
final class ClientErrorReportData extends Data
{
    public function __construct(
        public ClientErrorKind $kind,
        /** The error class, such as `TypeError`. */
        public string $name,
        /** The pathname the browser was on, without query or fragment. */
        public string $path,
        /** Short context for the failure, e.g. `request /users status 500`. */
        public ?string $info = null,
        /** `chunk-HASH.js:line:column` of the first frame. */
        public ?string $source = null,
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80', 'regex:/\A[A-Za-z][A-Za-z0-9_]*\z/'],
            'path' => ['required', 'string', 'max:200', 'regex:/\A\/[^?#\s]*\z/'],
            'info' => ['nullable', 'string', 'max:120', 'regex:/\A[A-Za-z0-9 _.:\/#()-]*\z/'],
            'source' => ['nullable', 'string', 'max:160', 'regex:/\A[A-Za-z0-9_.-]+\.js:\d+:\d+\z/'],
        ];
    }
}
