<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\EsxFiles\Support\EsxFileName;
use Modules\EsxFiles\Tests\Support\EsxFixtures;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2_private');
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->adjuster = EsxFixtures::user('PUBLIC_ADJUSTER');
    $this->file = EsxFixtures::file($this->adjuster, 'Smith claim');
});

it('hands out a link that expires within five minutes and audits who asked, without the link', function (): void {
    $response = $this->actingAs($this->adjuster)->getJson("/api/esx-files/{$this->file->uuid}/download")->assertOk();

    $expires = CarbonImmutable::parse($response->json('expires_at'));

    expect($response->json('url'))->toBeString()->not->toBeEmpty()
        ->and($expires->isBefore(now()->addMinutes(5)->addSecond()))->toBeTrue();

    $entry = Activity::query()->where('event', 'esx_file.downloaded')->sole();

    expect($entry->causer_id)->toBe($this->adjuster->id)
        ->and(json_encode($entry->properties))->not->toContain($response->json('url'));
});

it('redirects the web download to the signed link', function (): void {
    $this->actingAs($this->adjuster)->get("/esx-files/{$this->file->uuid}/download")->assertRedirect();
});

it('names a download after the estimate, safely', function (string $stored, string $expected): void {
    expect(EsxFileName::downloadName($stored))->toBe($expected);
})->with([
    'plain' => ['Smith claim', 'Smith claim.esx'],
    'already has the extension' => ['Smith claim.esx', 'Smith claim.esx'],
    'extension in capitals' => ['Smith claim.ESX', 'Smith claim.esx'],
    'path separators' => ['..\\..\\evil/name', '.. .. evil name.esx'],
    'control characters' => ["a\r\nb", 'a b.esx'],
    'nothing left' => ['///', 'estimate.esx'],
]);

it('derives the default name from an upload', function (): void {
    expect(EsxFileName::fromUpload('2026-01 Roof.esx'))->toBe('2026-01 Roof')
        ->and(EsxFileName::fromUpload('noextension'))->toBe('noextension')
        ->and(EsxFileName::fromUpload('.esx'))->toBe('estimate')
        ->and(mb_strlen(EsxFileName::fromUpload(str_repeat('é', 400).'.esx')))->toBe(EsxFileName::MAX_LENGTH);
});
