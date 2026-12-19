<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;
use Modules\Claims\Models\Claim;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\ScopeSheets\Jobs\GenerateScopeSheetPdfJob;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetExport;
use Modules\ScopeSheets\Models\ScopeSheetPresentation;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Modules\ScopeSheets\Models\ScopeSheetZonePhoto;
use Modules\Zones\Models\Zone;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2_private');
    config(['filesystems.disks.r2_private.bucket' => 'private-test', 'filesystems.disks.r2.bucket' => 'public-test']);
});

/** @param list<PermissionName> $permissions */
function sheetUser(array $permissions = [
    PermissionName::ViewClaim, PermissionName::ViewScopeSheet, PermissionName::CreateScopeSheet,
    PermissionName::UpdateScopeSheet, PermissionName::DeleteScopeSheet,
]): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

function sheetClaim(User $owner): Claim
{
    $claim = Claim::factory()->create(['user_id_ref_by' => $owner->id]);
    $customer = Customer::factory()->create();
    CustomerProperty::link($customer->id, $claim->property_id, PropertyRole::Owner);
    $claim->forceFill(['customer_id' => $customer->id])->save();

    return $claim;
}

function sheetPhoto(string $name = 'room.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($name, 640, 480);
}

/** A sheet with one front photo and one area with one photo, built through the routes. */
function filledSheet(User $actor, Claim $claim): ScopeSheet
{
    $base = "/claims/{$claim->uuid}/scope-sheet";
    test()->actingAs($actor)->post($base, ['description' => 'Water damage'])->assertRedirect($base);
    test()->actingAs($actor)->post("{$base}/presentation-photos/front_house", ['photos' => [sheetPhoto()]])->assertSessionHasNoErrors();
    test()->actingAs($actor)->post("{$base}/zones", ['zone_uuid' => Zone::factory()->create(['zone_name' => 'Kitchen'])->uuid, 'notes' => 'Ceiling ${claim_number} stain'])->assertSessionHasNoErrors();
    $area = ScopeSheetZone::query()->sole();
    test()->actingAs($actor)->post("{$base}/zones/{$area->uuid}/photos", ['photos' => [sheetPhoto('k.jpg')]])->assertSessionHasNoErrors();

    return ScopeSheet::query()->sole()->loadContents();
}

it('redirects a guest and answers 401 to the API', function (): void {
    $claim = Claim::factory()->create();

    $this->get("/claims/{$claim->uuid}/scope-sheet")->assertRedirect('/login');
    $this->getJson("/api/claims/{$claim->uuid}/scope-sheet")->assertUnauthorized();
    $this->postJson("/api/claims/{$claim->uuid}/scope-sheet/document")->assertUnauthorized();
});

it('refuses a user without the permission with 403', function (string $method, string $path): void {
    $actor = sheetUser([PermissionName::ViewClaim]);
    $claim = sheetClaim($actor);
    Sanctum::actingAs($actor);
    $uri = "/api/claims/{$claim->uuid}/scope-sheet".str_replace('{id}', $claim->uuid, $path);

    $this->json($method, $uri)->assertForbidden();
})->with([
    ['GET', ''],
    ['POST', ''],
    ['PATCH', ''],
    ['DELETE', ''],
    ['POST', '/document'],
    ['GET', '/document'],
    ['POST', '/zones'],
    ['POST', '/presentation-photos/front_house'],
    ['DELETE', '/zones/{id}/photos/{id}'],
]);

it('keeps another inspector out of a claim that is not theirs', function (): void {
    $claim = sheetClaim(sheetUser());
    $stranger = sheetUser();

    $this->actingAs($stranger)->get("/claims/{$claim->uuid}/scope-sheet")->assertForbidden();
    $this->actingAs($stranger)->post("/claims/{$claim->uuid}/scope-sheet", ['description' => null])->assertForbidden();
    expect(ScopeSheet::query()->count())->toBe(0);
});

it('answers 404 for a deleted claim', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $claim->delete();

    $this->actingAs($actor)->get("/claims/{$claim->uuid}/scope-sheet")->assertNotFound();
});

it('answers 422 to invalid input', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $base = "/claims/{$claim->uuid}/scope-sheet";
    $this->actingAs($actor)->post($base, ['description' => null]);

    $this->actingAs($actor)->postJson("{$base}/zones", ['zone_uuid' => 'nope'])->assertJsonValidationErrors('zone_uuid');
    $this->actingAs($actor)->postJson("{$base}/zones", ['zone_uuid' => $claim->uuid])->assertJsonValidationErrors('zone_uuid');
    $this->actingAs($actor)->post("{$base}/presentation-photos/front_house", ['photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])
        ->assertSessionHasErrors('photos.0');
    $this->actingAs($actor)->postJson("{$base}/document")->assertJsonValidationErrors('scope_sheet');
});

it('shows the screen before and after the sheet exists', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);

    $this->actingAs($actor)->get("/claims/{$claim->uuid}/scope-sheet")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Claims/ScopeSheet')
            ->where('sheet', null)
            ->where('page.claim_reference', $claim->claim_internal_id)
            ->where('page.max_front_house_photos', 3));

    filledSheet($actor, $claim);

    $this->actingAs($actor)->get("/claims/{$claim->uuid}/scope-sheet")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('sheet.zones.0.zone_name', 'Kitchen')
            ->has('sheet.front_house_photos', 1)
            ->where('sheet.pdf_current', false)
            ->where('sheet.registered_at', null));

    $this->actingAs($actor)->get("/claims/{$claim->uuid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('canViewScopeSheet', true)
            ->has('scopeSheetPhotos', 1)
            ->where('scopeSheetRegisteredAt', null));
});

it('keeps one sheet per claim', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $base = "/claims/{$claim->uuid}/scope-sheet";

    $this->actingAs($actor)->post($base, ['description' => null])->assertSessionHasNoErrors();
    $this->actingAs($actor)->post($base, ['description' => null])->assertSessionHasErrors('scope_sheet');

    expect(ScopeSheet::query()->count())->toBe(1);
});

it('stores photos privately as WebP and caps each property section', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $base = "/claims/{$claim->uuid}/scope-sheet";
    $this->actingAs($actor)->post($base, ['description' => null]);

    $this->actingAs($actor)->post("{$base}/presentation-photos/house_number", ['photos' => [sheetPhoto()]])->assertSessionHasNoErrors();
    $this->actingAs($actor)->post("{$base}/presentation-photos/house_number", ['photos' => [sheetPhoto()]])->assertSessionHasErrors('photos');
    $this->actingAs($actor)->post("{$base}/presentation-photos/front_house", ['photos' => [sheetPhoto(), sheetPhoto(), sheetPhoto(), sheetPhoto()]])
        ->assertSessionHasErrors('photos');

    $files = Storage::disk('r2_private')->allFiles();
    expect($files)->toHaveCount(1)
        ->and($files[0])->toStartWith('scope-sheets/')->toEndWith('.webp');
});

it('keeps positions gapless through removal and reordering', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $base = "/claims/{$claim->uuid}/scope-sheet";
    $this->actingAs($actor)->post($base, ['description' => null]);
    $this->actingAs($actor)->post("{$base}/presentation-photos/front_house", ['photos' => [sheetPhoto(), sheetPhoto(), sheetPhoto()]]);
    $sheet = ScopeSheet::query()->sole();
    [$first, $second, $third] = $sheet->presentationPhotos()->pluck('uuid')->all();

    $this->actingAs($actor)->put("{$base}/presentation-photos/front_house/order", ['uuids' => [$third, $first, $second]])->assertSessionHasNoErrors();
    expect($sheet->presentationPhotos()->pluck('uuid')->all())->toBe([$third, $first, $second]);

    $this->actingAs($actor)->put("{$base}/presentation-photos/front_house/order", ['uuids' => [$third, $first]])->assertSessionHasErrors('uuids');

    $removed = $sheet->presentationPhotos()->where('uuid', $first)->value('photo_path');
    $this->actingAs($actor)->delete("{$base}/presentation-photos/front_house/{$first}")->assertSessionHasNoErrors();

    expect($sheet->presentationPhotos()->pluck('photo_order')->all())->toBe([1, 2])
        ->and(Storage::disk('r2_private')->exists($removed))->toBeFalse();
});

it('renumbers areas when one is removed and takes its photos with it', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $base = "/claims/{$claim->uuid}/scope-sheet";
    filledSheet($actor, $claim);
    // The same catalogue zone twice: a house has several bedrooms.
    $bath = Zone::factory()->create();
    $this->actingAs($actor)->post("{$base}/zones", ['zone_uuid' => $bath->uuid]);
    $this->actingAs($actor)->post("{$base}/zones", ['zone_uuid' => $bath->uuid]);
    $kitchen = ScopeSheetZone::query()->orderBy('zone_order')->firstOrFail();
    $photo = $kitchen->photos()->value('photo_path');

    $this->actingAs($actor)->delete("{$base}/zones/{$kitchen->uuid}")->assertSessionHasNoErrors();

    expect(ScopeSheetZone::query()->orderBy('zone_order')->pluck('zone_order')->all())->toBe([1, 2])
        ->and(Storage::disk('r2_private')->exists($photo))->toBeFalse();
});

it('hands out the same photo link while it is fresh, then a new one', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    filledSheet($actor, $claim);
    Storage::disk('r2_private')->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expires): string => 'https://private.test/'.$path.'?until='.$expires->getTimestamp(),
    );
    // The start of a reuse window, so two minutes later is still inside it.
    $this->travelTo(now()->setTimestamp(intdiv(now()->getTimestamp(), 600) * 600 + 600));
    Sanctum::actingAs($actor);
    $link = fn (): string => (string) $this->getJson("/api/claims/{$claim->uuid}/scope-sheet")->json('front_house_photos.0.url');

    $first = $link();
    // A photo of a client's home is a standard private file: 15 minutes at most.
    expect((int) Str::after($first, 'until='))->toBe(now()->addMinutes(15)->getTimestamp());
    $this->travel(2)->minutes();
    expect($link())->toBe($first);

    $this->travel(10)->minutes();
    expect($link())->not->toBe($first);
});

it('registers the sheet by queuing its PDF', function (): void {
    Queue::fake();
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $sheet = filledSheet($actor, $claim);

    $this->actingAs($actor)->post("/claims/{$claim->uuid}/scope-sheet/document")->assertSessionHasNoErrors();

    Queue::assertPushedOn('heavy', GenerateScopeSheetPdfJob::class, fn (GenerateScopeSheetPdfJob $job): bool => $job->sheetUuid === $sheet->uuid);
});

it('writes the PDF, serves it by a short link and marks it outdated after a change', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $sheet = filledSheet($actor, $claim);
    Storage::disk('r2_private')->buildTemporaryUrlsUsing(fn (string $path): string => 'https://private.test/'.$path);

    // The queue is `sync` in tests, so registering prints at once.
    $this->actingAs($actor)->post("/claims/{$claim->uuid}/scope-sheet/document")->assertSessionHasNoErrors();

    $export = ScopeSheetExport::query()->sole();
    expect($export->revision)->toBe($sheet->revision)
        ->and(Storage::disk('r2_private')->get($export->full_pdf_path))->toStartWith('%PDF');

    $this->actingAs($actor)->getJson("/claims/{$claim->uuid}/scope-sheet/document")
        ->assertOk()
        ->assertJsonStructure(['url', 'expires_at']);

    $this->actingAs($actor)->patch("/claims/{$claim->uuid}/scope-sheet", ['description' => 'Changed']);
    Sanctum::actingAs($actor);
    $this->getJson("/api/claims/{$claim->uuid}/scope-sheet")->assertOk()->assertJsonPath('pdf_current', false);

    $previous = $export->full_pdf_path;
    $this->postJson("/api/claims/{$claim->uuid}/scope-sheet/document")->assertAccepted();

    expect(ScopeSheetExport::query()->count())->toBe(1)
        ->and(Storage::disk('r2_private')->exists($previous))->toBeFalse();
    $this->getJson("/api/claims/{$claim->uuid}/scope-sheet")->assertJsonPath('pdf_current', true);
});

it('deletes a sheet with every stored object', function (): void {
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    filledSheet($actor, $claim);
    $this->actingAs($actor)->post("/claims/{$claim->uuid}/scope-sheet/document");

    $this->actingAs($actor)->delete("/claims/{$claim->uuid}/scope-sheet")->assertRedirect();

    expect(ScopeSheet::query()->count())->toBe(0)
        ->and(ScopeSheetZone::query()->count())->toBe(0)
        ->and(Storage::disk('r2_private')->allFiles())->toBe([]);
});

it('audits the sheet without its free text', function (): void {
    $actor = sheetUser();
    filledSheet($actor, sheetClaim($actor));

    $logged = Activity::query()->where('log_name', 'scope_sheet')->get()->toJson();

    expect($logged)->not->toBe('[]')->not->toContain('Water damage');
});

/** Rows only: the caps count them and never open the object. */
function areaWithPhotos(ScopeSheet $sheet, Zone $zone, int $position, int $photos): ScopeSheetZone
{
    $area = new ScopeSheetZone;
    $area->scope_sheet_id = $sheet->id;
    $area->zone_id = $zone->id;
    $area->zone_order = $position;
    $area->save();

    for ($order = 1; $order <= $photos; $order++) {
        $photo = new ScopeSheetZonePhoto;
        $photo->scope_sheet_zone_id = $area->id;
        $photo->photo_path = "scope-sheets/{$sheet->uuid}/photos/{$position}-{$order}.webp";
        $photo->photo_order = $order;
        $photo->save();
    }

    return $area;
}

/** @return array{User, string, ScopeSheet} an inspector, the sheet's web address and the sheet */
function emptySheet(): array
{
    $actor = sheetUser();
    $claim = sheetClaim($actor);
    $base = "/claims/{$claim->uuid}/scope-sheet";
    test()->actingAs($actor)->post($base, ['description' => null])->assertRedirect($base);

    return [$actor, $base, ScopeSheet::query()->sole()];
}

it('holds at most 20 areas', function (): void {
    [$actor, $base, $sheet] = emptySheet();
    $zone = Zone::factory()->create();

    foreach (range(1, ScopeSheet::MAX_ZONES) as $position) {
        areaWithPhotos($sheet, $zone, $position, 0);
    }

    $this->actingAs($actor)->post("{$base}/zones", ['zone_uuid' => $zone->uuid])->assertSessionHasErrors('zone_uuid');
    expect(ScopeSheetZone::query()->count())->toBe(20);
});

it('holds at most 12 photos in an area', function (): void {
    [$actor, $base, $sheet] = emptySheet();
    $area = areaWithPhotos($sheet, Zone::factory()->create(), 1, ScopeSheetZone::MAX_PHOTOS);

    $this->actingAs($actor)->post("{$base}/zones/{$area->uuid}/photos", ['photos' => [sheetPhoto()]])
        ->assertSessionHasErrors('photos');
    expect(ScopeSheetZonePhoto::query()->count())->toBe(12)
        ->and(Storage::disk('r2_private')->allFiles())->toBeEmpty();
});

it('holds at most 120 area photos across the sheet', function (): void {
    [$actor, $base, $sheet] = emptySheet();
    $zone = Zone::factory()->create();

    foreach (range(1, 10) as $position) {
        areaWithPhotos($sheet, $zone, $position, ScopeSheetZone::MAX_PHOTOS);
    }

    $last = areaWithPhotos($sheet, $zone, 11, 0);

    $this->actingAs($actor)->post("{$base}/zones/{$last->uuid}/photos", ['photos' => [sheetPhoto()]])
        ->assertSessionHasErrors(['photos' => 'A scope sheet holds at most 120 area photos.']);
});

it('leaves no object behind when the photos cannot be saved', function (): void {
    [$actor, $base] = emptySheet();
    ScopeSheetPresentation::creating(static function (): void {
        throw new RuntimeException('The database is gone.');
    });

    $this->actingAs($actor)->post("{$base}/presentation-photos/front_house", ['photos' => [sheetPhoto(), sheetPhoto()]])
        ->assertServerError();

    expect(Storage::disk('r2_private')->allFiles())->toBeEmpty();
});

it('keeps the newer PDF when an older print finishes last', function (): void {
    [, , $sheet] = emptySheet();
    $newer = new ScopeSheetExport;
    $newer->scope_sheet_id = $sheet->id;
    $newer->full_pdf_path = "scope-sheets/{$sheet->uuid}/newer.pdf";
    $newer->revision = $sheet->revision + 1;
    $newer->generated_by = $sheet->generated_by;
    $newer->save();

    app()->call([new GenerateScopeSheetPdfJob($sheet->uuid, $sheet->generated_by), 'handle']);

    expect(ScopeSheetExport::query()->sole()->full_pdf_path)->toBe($newer->full_pdf_path)
        ->and(Storage::disk('r2_private')->allFiles())->toBeEmpty();
});

it('records a PDF that could not be printed', function (): void {
    [, , $sheet] = emptySheet();

    (new GenerateScopeSheetPdfJob($sheet->uuid, $sheet->generated_by))->failed();

    expect(Activity::query()->where('description', 'scope_sheet.pdf_failed')->exists())->toBeTrue();
});
