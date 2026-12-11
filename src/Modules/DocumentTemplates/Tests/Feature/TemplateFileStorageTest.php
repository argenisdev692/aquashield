<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Support\TemplateFileStorage;
use Shared\Domain\Ports\PrivateStoragePort;

/*
 * No database and no object store: the port is replaced, so this proves the
 * module's own rules (private visibility, unguessable key, slugged name).
 * The faked disk cannot report visibility on Windows.
 */

it('writes a private object under an unguessable key with a safe name', function (string $original, string $expected): void {
    $storage = $this->mock(PrivateStoragePort::class);
    $storage->shouldReceive('putFromPath')
        ->once()
        ->withArgs(fn (string $key, string $localPath, string $visibility): bool => $visibility === 'private' && is_file($localPath))
        ->andReturnUsing(fn (string $key): string => $key);

    $key = app(TemplateFileStorage::class)->store(
        TemplateKind::General,
        UploadedFile::fake()->createWithContent($original, '%PDF-1.7'),
    );

    expect($key)->toMatch('#^document-templates/[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}/'.preg_quote($expected, '#').'$#');
})->with([
    'spaces and case' => ['Roof Estimate FINAL.PDF', 'roof-estimate-final.pdf'],
    'nothing usable' => ['###.pdf', 'template.pdf'],
]);

it('hands out a link that saves the file under its own name', function (): void {
    $storage = $this->mock(PrivateStoragePort::class);
    $storage->shouldReceive('temporaryUrl')
        ->once()
        ->withArgs(fn (string $key, DateTimeInterface $expiresAt, ?string $downloadName): bool => $downloadName === 'agreement.html')
        ->andReturn('https://signed.example/agreement');

    expect(app(TemplateFileStorage::class)->link('document-templates/x/agreement.html')->url)
        ->toBe('https://signed.example/agreement');
});

it('keeps a committed write when the old object cannot be deleted', function (): void {
    Exceptions::fake();
    $storage = $this->mock(PrivateStoragePort::class);
    $storage->shouldReceive('delete')->once()->andThrow(new RuntimeException('store down'));

    app(TemplateFileStorage::class)->forget('document-templates/x/a.pdf');

    Exceptions::assertReported(RuntimeException::class);
});
