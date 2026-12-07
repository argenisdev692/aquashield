<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Portfolios\Actions\SavePortfolioAction;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\PortfolioImage;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Exceptions\StorageWriteException;
use Shared\Domain\Ports\StoragePort;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2');
});

/** @param list<PermissionName> $permissions */
function galleryActor(array $permissions = [PermissionName::CreatePortfolio, PermissionName::UpdatePortfolio]): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** A gallery of $count images at positions 0..n-1, with an object behind each. */
function galleryOf(int $count): Portfolio
{
    $portfolio = Portfolio::factory()->create();

    foreach (range(0, $count - 1) as $position) {
        $path = "portfolios/seed-{$position}.webp";
        Storage::disk('r2')->put($path, 'seed');
        PortfolioImage::factory()->create(['portfolio_id' => $portfolio->id, 'path' => $path, 'position' => $position]);
    }

    return $portfolio;
}

/** @return list<string> image uuids, in gallery order */
function galleryOrder(Portfolio $portfolio): array
{
    return $portfolio->images()->pluck('uuid')->all();
}

function pngUpload(string $name = 'job.png', int $size = 120): UploadedFile
{
    return UploadedFile::fake()->image($name, $size, $size);
}

it('stores the images of a new portfolio re-encoded to WebP, in the order sent', function (): void {
    $this->actingAs(galleryActor());

    $this->post('/portfolios', [
        'title' => 'Qxgallery',
        'images' => [pngUpload('one.png'), pngUpload('two.png')],
    ])->assertSessionHasNoErrors();

    $portfolio = Portfolio::query()->sole();
    $images = $portfolio->images;

    expect($images)->toHaveCount(2)
        ->and($images->pluck('position')->all())->toBe([0, 1]);

    foreach ($images as $image) {
        expect($image->path)->toStartWith('portfolios/')->toEndWith('.webp');
        Storage::disk('r2')->assertExists($image->path);
        expect(substr((string) Storage::disk('r2')->get($image->path), 0, 4))->toBe('RIFF');
    }
});

it('appends uploads after the existing images', function (): void {
    $portfolio = galleryOf(2);
    $this->actingAs(galleryActor());

    $this->post("/portfolios/{$portfolio->uuid}/images", ['images' => [pngUpload()]])
        ->assertSessionHasNoErrors();

    expect($portfolio->images()->pluck('position')->all())->toBe([0, 1, 2]);
});

it('refuses uploads that would pass the cap and stores nothing', function (): void {
    $portfolio = galleryOf(Portfolio::MAX_IMAGES - 1);
    $before = count(Storage::disk('r2')->allFiles());
    $this->actingAs(galleryActor());

    $this->postJson("/portfolios/{$portfolio->uuid}/images", ['images' => [pngUpload('a.png'), pngUpload('b.png')]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('images');

    expect($portfolio->images()->count())->toBe(Portfolio::MAX_IMAGES - 1)
        ->and(Storage::disk('r2')->allFiles())->toHaveCount($before);
});

it('refuses more than the cap in one request, on create too', function (): void {
    $this->actingAs(galleryActor());
    $tooMany = array_map(static fn (int $n): UploadedFile => pngUpload("n{$n}.png", 40), range(1, Portfolio::MAX_IMAGES + 1));

    $this->postJson('/portfolios', ['title' => 'Qxmany', 'images' => $tooMany])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('images');

    expect(Portfolio::query()->count())->toBe(0)->and(Storage::disk('r2')->allFiles())->toBe([]);
});

it('rejects files that are not safe images', function (UploadedFile $file): void {
    $portfolio = galleryOf(1);
    $this->actingAs(galleryActor());

    $this->postJson("/portfolios/{$portfolio->uuid}/images", ['images' => [$file]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('images.0');

    expect($portfolio->images()->count())->toBe(1);
})->with([
    'a php file' => fn () => UploadedFile::fake()->create('payload.php', 20, 'application/x-httpd-php'),
    'a pdf' => fn () => UploadedFile::fake()->create('plan.pdf', 20, 'application/pdf'),
    'an svg' => fn () => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml'),
    'too small' => fn () => UploadedFile::fake()->image('tiny.png', 31, 31),
    'too large in pixels' => fn () => UploadedFile::fake()->image('huge.png', 4097, 40),
    'too large in bytes' => fn () => UploadedFile::fake()->image('heavy.png', 100, 100)->size(5121),
]);

it('requires at least one image to add', function (): void {
    $portfolio = galleryOf(1);
    $this->actingAs(galleryActor());

    $this->postJson("/portfolios/{$portfolio->uuid}/images", [])->assertJsonValidationErrors('images');
    $this->postJson("/portfolios/{$portfolio->uuid}/images", ['images' => []])->assertJsonValidationErrors('images');
});

it('does not touch the gallery of a deleted portfolio', function (): void {
    $portfolio = galleryOf(1);
    $portfolio->delete();
    $this->actingAs(galleryActor());

    $this->postJson("/portfolios/{$portfolio->uuid}/images", ['images' => [pngUpload()]])->assertNotFound();
    $this->deleteJson("/portfolios/{$portfolio->uuid}/images/".galleryOrder($portfolio)[0])->assertNotFound();
});

it('removes an image, deletes its object and closes the gap', function (): void {
    $portfolio = galleryOf(3);
    [$first, $middle, $last] = galleryOrder($portfolio);
    $removedPath = PortfolioImage::query()->where('uuid', $middle)->value('path');
    $this->actingAs(galleryActor());

    $this->delete("/portfolios/{$portfolio->uuid}/images/{$middle}")->assertSessionHasNoErrors();

    expect(galleryOrder($portfolio))->toBe([$first, $last])
        ->and($portfolio->images()->pluck('position')->all())->toBe([0, 1]);
    Storage::disk('r2')->assertMissing($removedPath);
    Storage::disk('r2')->assertExists('portfolios/seed-0.webp');
    Storage::disk('r2')->assertExists('portfolios/seed-2.webp');
});

it('answers 404 for an image that is unknown or belongs to another portfolio', function (): void {
    $portfolio = galleryOf(1);
    $other = galleryOf(1);
    $foreign = galleryOrder($other)[0];
    $this->actingAs(galleryActor());

    $this->deleteJson("/portfolios/{$portfolio->uuid}/images/0198f000-0000-7000-8000-000000000000")->assertNotFound();
    $this->deleteJson("/portfolios/{$portfolio->uuid}/images/{$foreign}")->assertNotFound();
    $this->deleteJson("/portfolios/{$portfolio->uuid}/images/1")->assertNotFound();

    expect($other->images()->count())->toBe(1);
});

it('reorders the whole gallery', function (): void {
    $portfolio = galleryOf(3);
    [$a, $b, $c] = galleryOrder($portfolio);
    $this->actingAs(galleryActor());

    $this->put("/portfolios/{$portfolio->uuid}/images/order", ['order' => [$c, $a, $b]])
        ->assertSessionHasNoErrors();

    expect(galleryOrder($portfolio))->toBe([$c, $a, $b])
        ->and($portfolio->images()->pluck('position')->all())->toBe([0, 1, 2]);
});

it('refuses a reorder that does not name every image exactly once', function (string $case): void {
    $portfolio = galleryOf(3);
    $stranger = galleryOrder(galleryOf(1))[0];
    [$a, $b, $c] = galleryOrder($portfolio);
    $order = match ($case) {
        'a missing image' => [$c, $a],
        'a stranger instead of one' => [$c, $a, $stranger],
        'one more than exist' => [$a, $b, $c, $stranger],
    };
    $this->actingAs(galleryActor());

    $this->putJson("/portfolios/{$portfolio->uuid}/images/order", ['order' => $order])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('order');

    expect(galleryOrder($portfolio))->toBe([$a, $b, $c]);
})->with(['a missing image', 'a stranger instead of one', 'one more than exist']);

it('validates the shape of a reorder', function (): void {
    $portfolio = galleryOf(2);
    [$a] = galleryOrder($portfolio);
    $this->actingAs(galleryActor());

    $this->putJson("/portfolios/{$portfolio->uuid}/images/order", [])->assertJsonValidationErrors('order');
    $this->putJson("/portfolios/{$portfolio->uuid}/images/order", ['order' => ['1']])->assertJsonValidationErrors('order.0');
    $this->putJson("/portfolios/{$portfolio->uuid}/images/order", ['order' => [$a, $a]])->assertJsonValidationErrors('order.0');
});

it('removes the objects it wrote when the portfolio cannot be saved', function (): void {
    $this->actingAs(galleryActor());

    // The second upload fails at the store: the first object must not stay behind.
    $storage = $this->mock(StoragePort::class);
    $storage->shouldReceive('put')->once()->andReturn('portfolios/first.webp');
    $storage->shouldReceive('put')->once()->andThrow(StorageWriteException::forPath('portfolios/second.webp'));
    $storage->shouldReceive('delete')->once()->with('portfolios/first.webp')->andReturnTrue();

    $this->withoutExceptionHandling();

    expect(fn () => $this->post('/portfolios', [
        'title' => 'Qxfails',
        'images' => [pngUpload('one.png'), pngUpload('two.png')],
    ]))->toThrow(StorageWriteException::class);

    expect(Portfolio::query()->count())->toBe(0);
});

it('removes the stored objects when the transaction cannot complete', function (): void {
    // The portfolio is gone by the time the lock is taken: the objects written before it must go too.
    $storage = $this->mock(StoragePort::class);
    $storage->shouldReceive('put')->once()->andReturn('portfolios/orphan.webp');
    $storage->shouldReceive('delete')->once()->with('portfolios/orphan.webp')->andReturnTrue();

    expect(fn () => app(SavePortfolioAction::class)->execute(
        ['title' => 'Qxghost'],
        galleryActor()->id,
        '0198f000-0000-7000-8000-000000000000',
        [pngUpload()],
    ))->toThrow(ModelNotFoundException::class);
});

it('does not fail a committed removal when the object cannot be deleted', function (): void {
    $portfolio = galleryOf(2);
    [, $second] = galleryOrder($portfolio);
    $this->actingAs(galleryActor());

    $storage = $this->mock(StoragePort::class);
    $storage->shouldReceive('delete')->once()->andReturnFalse();

    $this->delete("/portfolios/{$portfolio->uuid}/images/{$second}")->assertSessionHasNoErrors();

    expect($portfolio->images()->count())->toBe(1);
});

it('audits the gallery changes', function (): void {
    $portfolio = galleryOf(2);
    [$a, $b] = galleryOrder($portfolio);
    $this->actingAs(galleryActor());

    $this->post("/portfolios/{$portfolio->uuid}/images", ['images' => [pngUpload()]]);
    $this->put("/portfolios/{$portfolio->uuid}/images/order", ['order' => [$b, $a, galleryOrder($portfolio)[2]]]);
    $this->delete("/portfolios/{$portfolio->uuid}/images/{$a}");

    $events = Activity::query()->where('log_name', 'portfolio-image')->orderBy('id')->pluck('event')->all();

    expect($events)->toContain('created', 'updated', 'deleted');
});
