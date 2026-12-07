<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Support\PortfolioImageStorage;
use Shared\Domain\Exceptions\ImageDecodingException;
use Shared\Domain\Ports\ImageOptimizerPort;
use Shared\Domain\Ports\StoragePort;

/*
 * No database and no GD: both ports are replaced, so this proves the module's
 * own rules (public key under portfolios/, all-or-nothing, 422 on a bad image).
 */

it('stores the optimizer output under a portfolios key with public visibility', function (): void {
    $optimizer = $this->mock(ImageOptimizerPort::class);
    $optimizer->shouldReceive('toWebp')->once()->andReturn('webp-bytes');
    $storage = $this->mock(StoragePort::class);
    $storage->shouldReceive('put')
        ->once()
        ->withArgs(fn (string $path, string $contents, string $visibility): bool => str_starts_with($path, 'portfolios/')
            && str_ends_with($path, '.webp')
            && $contents === 'webp-bytes'
            && $visibility === 'public')
        ->andReturnUsing(fn (string $path): string => $path);

    $key = app(PortfolioImageStorage::class)->store(UploadedFile::fake()->image('a.png', 100, 100));

    expect($key)->toStartWith('portfolios/')->toEndWith('.webp');
});

it('turns an undecodable image into a 422 on the images field and stores nothing', function (): void {
    $optimizer = $this->mock(ImageOptimizerPort::class);
    $optimizer->shouldReceive('toWebp')->once()->andThrow(ImageDecodingException::unreadable());
    $storage = $this->mock(StoragePort::class);
    $storage->shouldNotReceive('put');

    try {
        app(PortfolioImageStorage::class)->store(UploadedFile::fake()->image('a.png', 100, 100));
        $this->fail('Expected a ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('images');
    }
});

it('removes what it already wrote when a later file fails', function (): void {
    $optimizer = $this->mock(ImageOptimizerPort::class);
    $optimizer->shouldReceive('toWebp')->once()->andReturn('ok');
    $optimizer->shouldReceive('toWebp')->once()->andThrow(ImageDecodingException::unreadable());
    $storage = $this->mock(StoragePort::class);
    $storage->shouldReceive('put')->once()->andReturn('portfolios/first.webp');
    $storage->shouldReceive('delete')->once()->with('portfolios/first.webp')->andReturnTrue();

    expect(fn () => app(PortfolioImageStorage::class)->storeAll([
        UploadedFile::fake()->image('a.png', 100, 100),
        UploadedFile::fake()->image('b.png', 100, 100),
    ]))->toThrow(ValidationException::class);
});

it('does not fail when an orphaned object cannot be deleted', function (): void {
    $storage = $this->mock(StoragePort::class);
    $storage->shouldReceive('delete')->with('portfolios/a.webp')->once()->andReturnFalse();
    $storage->shouldReceive('delete')->with('portfolios/b.webp')->once()->andThrow(new RuntimeException('provider down'));

    app(PortfolioImageStorage::class)->forget(['portfolios/a.webp', 'portfolios/b.webp']);

    expect(true)->toBeTrue();
});
