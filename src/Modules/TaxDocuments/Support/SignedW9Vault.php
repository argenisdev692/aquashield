<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Support;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Str;
use RuntimeException;
use Shared\Domain\Ports\PrivateStoragePort;
use Throwable;

/**
 * Signed forms print the full number, so the object store only ever receives
 * them encrypted, and they leave through the application, never by a link.
 */
final readonly class SignedW9Vault
{
    public function __construct(private PrivateStoragePort $storage, private Encrypter $encrypter) {}

    /** @return array{path: string, sha256: string} the key and the checksum of the clear file */
    public function store(string $pdf): array
    {
        $path = $this->storage->put(
            'tax-documents/'.Str::uuid7().'/w9.enc',
            (string) $this->encrypter->encrypt($pdf, false),
            'private',
        );

        return ['path' => $path, 'sha256' => hash('sha256', $pdf)];
    }

    public function read(string $path, string $sha256): string
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'w9');

        try {
            // Only ciphertext touches the disk.
            $this->storage->copyToLocal($path, $copy);
            $pdf = (string) $this->encrypter->decrypt((string) file_get_contents($copy), false);
        } finally {
            @unlink($copy);
        }

        if (! hash_equals($sha256, hash('sha256', $pdf))) {
            throw new RuntimeException('The stored W-9 does not match its checksum.');
        }

        return $pdf;
    }

    /** Best effort: undoes a store whose record was not written. */
    public function forget(string $path): void
    {
        try {
            $this->storage->delete($path);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
