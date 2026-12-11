<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Shared\Domain\Ports\PrivateStoragePort;
use Shared\Domain\Ports\StoragePort;
use Shared\Infrastructure\Storage\R2PrivateStorageAdapter;

it('never falls back to the public bucket', function (?string $bucket): void {
    config(['filesystems.disks.r2.bucket' => 'public-bucket', 'filesystems.disks.r2_private.bucket' => $bucket]);

    expect(fn () => app(PrivateStoragePort::class))->toThrow(RuntimeException::class, 'Set R2_PRIVATE_BUCKET');
})->with(['not set' => null, 'empty' => '', 'the public one' => 'public-bucket']);

it('signs the attachment name into a download link', function (): void {
    // Signing is local: no request leaves the process.
    config([
        'filesystems.disks.r2.bucket' => 'public-bucket',
        'filesystems.disks.r2_private.bucket' => 'private-bucket',
        'filesystems.disks.r2_private.key' => 'test-key',
        'filesystems.disks.r2_private.secret' => 'test-secret',
        'filesystems.disks.r2_private.region' => 'auto',
        'filesystems.disks.r2_private.endpoint' => 'https://storage.invalid',
    ]);
    Storage::forgetDisk('r2_private');
    $storage = app(PrivateStoragePort::class);
    $expiresAt = now()->addMinutes(15);

    expect(rawurldecode($storage->temporaryUrl('a/b.html', $expiresAt, 'My "terms".html')))
        ->toContain('response-content-disposition=attachment; filename="My \"terms\".html"')
        ->and($storage->temporaryUrl('a/b.html', $expiresAt))->not->toContain('response-content-disposition');
});

it('keeps documents on a disk of their own with no public address', function (): void {
    expect(app(PrivateStoragePort::class))->toBeInstanceOf(R2PrivateStorageAdapter::class)
        ->and(app(StoragePort::class))->not->toBeInstanceOf(PrivateStoragePort::class)
        ->and(config('filesystems.disks.r2_private'))->not->toHaveKey('url');
});
