<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Portfolios\Enums\PortfolioStatus;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\PortfolioImage;
use Modules\Portfolios\Models\ProjectType;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2');
    // The test environment has no compiled Vite manifest, so no page entry can be resolved.
    $this->withoutVite();
});

/** @return list<PermissionName> */
function portfolioPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => preg_match(
            '/^(VIEW_ANY|VIEW|CREATE|UPDATE|DELETE|RESTORE|BULK_DELETE|BULK_RESTORE)_PORTFOLIO$/',
            $permission->value,
        ) === 1,
    ));
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function portfolioActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? portfolioPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function portfolioTitles(string $query = ''): array
{
    $titles = [];

    test()->get('/portfolios'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$titles): void {
            $page->component('Portfolios/Index', false);
            $titles = array_column($page->toArray()['props']['portfolios']['data'], 'title');
        });

    return $titles;
}

dataset('portfolio routes', [
    'index' => ['GET', '/portfolios', PermissionName::ViewAnyPortfolio],
    'create' => ['GET', '/portfolios/create', PermissionName::CreatePortfolio],
    'store' => ['POST', '/portfolios', PermissionName::CreatePortfolio],
    'bulk delete' => ['POST', '/portfolios/bulk-delete', PermissionName::BulkDeletePortfolio],
    'bulk restore' => ['POST', '/portfolios/bulk-restore', PermissionName::BulkRestorePortfolio],
    'show' => ['GET', '/portfolios/{uuid}', PermissionName::ViewPortfolio],
    'edit' => ['GET', '/portfolios/{uuid}/edit', PermissionName::UpdatePortfolio],
    'update' => ['PUT', '/portfolios/{uuid}', PermissionName::UpdatePortfolio],
    'destroy' => ['DELETE', '/portfolios/{uuid}', PermissionName::DeletePortfolio],
    'restore' => ['PATCH', '/portfolios/{uuid}/restore', PermissionName::RestorePortfolio],
    'add images' => ['POST', '/portfolios/{uuid}/images', PermissionName::UpdatePortfolio],
    'reorder images' => ['PUT', '/portfolios/{uuid}/images/order', PermissionName::UpdatePortfolio],
    'remove image' => ['DELETE', '/portfolios/{uuid}/images/0198f000-0000-7000-8000-000000000000', PermissionName::UpdatePortfolio],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', Portfolio::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('portfolio routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        portfolioPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $portfolio = Portfolio::factory()->create();

    $this->actingAs(portfolioActor($others))
        ->json($method, str_replace('{uuid}', $portfolio->uuid, $uri), ['uuids' => [$portfolio->uuid]])
        ->assertForbidden();

    expect(Portfolio::query()->count())->toBe(1);
})->with('portfolio routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(portfolioActor());
    $unknown = '/portfolios/0198f000-0000-7000-8000-000000000000';

    $this->get('/portfolios/1')->assertNotFound();
    $this->get($unknown)->assertNotFound();
    $this->get("{$unknown}/edit")->assertNotFound();
    $this->put($unknown, [])->assertNotFound();
    $this->delete($unknown)->assertNotFound();
    $this->patch("{$unknown}/restore")->assertNotFound();
});

it('creates a portfolio with a canonical title and ignores server-owned fields', function (): void {
    $type = ProjectType::factory()->create();
    $other = ProjectType::factory()->create();
    $actor = portfolioActor();

    $response = $this->actingAs($actor)->post('/portfolios', [
        'title' => '  Qxflood    restoration ',
        'description' => 'Whole-house drying.',
        'project_type_uuid' => $type->uuid,
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => 999,
        'project_type_id' => $other->id,
    ]);

    $portfolio = Portfolio::query()->sole();
    $response->assertRedirect("/portfolios/{$portfolio->uuid}");

    expect($portfolio->title)->toBe('Qxflood restoration')
        ->and($portfolio->status)->toBe(PortfolioStatus::Active)
        ->and($portfolio->project_type_id)->toBe($type->id)
        ->and($portfolio->user_id)->toBe($actor->id)
        ->and($portfolio->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000');
});

it('creates a portfolio with no project type, and clears one on update', function (): void {
    $this->actingAs(portfolioActor());

    $this->post('/portfolios', ['title' => 'Qxloose'])->assertSessionHasNoErrors();
    $portfolio = Portfolio::query()->sole();
    expect($portfolio->project_type_id)->toBeNull();

    $type = ProjectType::factory()->create();
    $this->put("/portfolios/{$portfolio->uuid}", ['project_type_uuid' => $type->uuid]);
    expect($portfolio->refresh()->project_type_id)->toBe($type->id);

    $this->put("/portfolios/{$portfolio->uuid}", ['project_type_uuid' => null]);
    expect($portfolio->refresh()->project_type_id)->toBeNull();
});

it('exposes the portfolio without any numeric id, object key or owner id', function (): void {
    $type = ProjectType::factory()->create(['title' => 'Qxmould']);
    $portfolio = Portfolio::factory()->for($type, 'projectType')->create(['title' => 'Qxcase']);
    PortfolioImage::factory()->create(['portfolio_id' => $portfolio->id, 'path' => 'portfolios/secret-key.webp']);

    $this->actingAs(portfolioActor())
        ->get("/portfolios/{$portfolio->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portfolios/Show', false)
            ->where('portfolio.data.title', 'Qxcase')
            ->where('portfolio.data.status', 'active')
            ->where('portfolio.data.project_type_uuid', $type->uuid)
            ->where('portfolio.data.project_type_title', 'Qxmould')
            ->where('portfolio.data.images_count', 1)
            ->has('portfolio.images', 1)
            ->missing('portfolio.data.id')
            ->missing('portfolio.data.user_id')
            ->missing('portfolio.data.project_type_id')
            ->missing('portfolio.images.0.path')
            ->missing('portfolio.images.0.id'));
});

it('offers the active project types and the statuses to the form', function (): void {
    ProjectType::factory()->create(['title' => 'Qxbeta']);
    ProjectType::factory()->create(['title' => 'Qxalpha']);
    ProjectType::factory()->create(['title' => 'Qxgone'])->delete();

    $this->actingAs(portfolioActor())
        ->get('/portfolios/create')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portfolios/Create', false)
            ->has('projectTypes', 2)
            ->where('statuses.0.value', 'active')
            ->where('statuses.1.value', 'inactive'));
});

it('rejects invalid input', function (array $payload, string $field): void {
    $this->actingAs(portfolioActor())
        ->postJson('/portfolios', ['title' => 'Qxvalid', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Portfolio::query()->count())->toBe(0);
})->with([
    'no title' => [['title' => ''], 'title'],
    'title too long' => [['title' => str_repeat('a', 256)], 'title'],
    'description too long' => [['description' => str_repeat('a', 5001)], 'description'],
    'unknown status' => [['status' => 'published'], 'status'],
    'null status' => [['status' => null], 'status'],
    'project type not a uuid' => [['project_type_uuid' => '1'], 'project_type_uuid'],
    'unknown project type' => [['project_type_uuid' => '0198f000-0000-7000-8000-000000000000'], 'project_type_uuid'],
    'images not a list' => [['images' => 'photo.png'], 'images'],
]);

it('refuses a deleted project type on create and on update', function (): void {
    $deleted = ProjectType::factory()->create();
    $deleted->delete();
    $portfolio = Portfolio::factory()->create();
    $this->actingAs(portfolioActor());

    $this->postJson('/portfolios', ['title' => 'Qxnew', 'project_type_uuid' => $deleted->uuid])
        ->assertJsonValidationErrors('project_type_uuid');
    $this->putJson("/portfolios/{$portfolio->uuid}", ['project_type_uuid' => $deleted->uuid])
        ->assertJsonValidationErrors('project_type_uuid');

    expect(Portfolio::query()->sole()->project_type_id)->toBe($portfolio->project_type_id);
});

it('updates only what was sent and keeps a portfolio editable after its project type was deleted', function (): void {
    $portfolio = Portfolio::factory()->create(['title' => 'Qxold', 'description' => 'Keep']);
    $portfolio->projectType->delete();

    $this->actingAs(portfolioActor())
        ->put("/portfolios/{$portfolio->uuid}", ['status' => 'inactive'])
        ->assertRedirect("/portfolios/{$portfolio->uuid}");

    $portfolio->refresh();

    expect($portfolio->status)->toBe(PortfolioStatus::Inactive)
        ->and($portfolio->title)->toBe('Qxold')
        ->and($portfolio->description)->toBe('Keep');

    $this->get("/portfolios/{$portfolio->uuid}")
        ->assertInertia(fn (Assert $page) => $page->has('portfolio.data.project_type_title'));
});

it('refuses to restore a portfolio into a deleted project type', function (): void {
    $portfolio = Portfolio::factory()->create();
    $portfolio->delete();
    $portfolio->projectType->delete();
    $loose = Portfolio::factory()->withoutProjectType()->create();
    $loose->delete();
    $this->actingAs(portfolioActor());

    $this->patchJson("/portfolios/{$portfolio->uuid}/restore")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');
    $this->postJson('/portfolios/bulk-restore', ['uuids' => [$portfolio->uuid, $loose->uuid]])
        ->assertUnprocessable();

    $this->assertSoftDeleted($portfolio);
    $this->assertSoftDeleted($loose);

    // One with no project type has nothing to wait for.
    $this->patch("/portfolios/{$loose->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($loose);

    $portfolio->projectType->restore();
    $this->patch("/portfolios/{$portfolio->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($portfolio);
});

it('audits creation, a change, deletion and restoration', function (): void {
    $actor = portfolioActor();
    $first = ProjectType::factory()->create();
    $second = ProjectType::factory()->create();
    $this->actingAs($actor);

    $this->post('/portfolios', ['title' => 'Qxaudit', 'project_type_uuid' => $first->uuid]);
    $portfolio = Portfolio::query()->sole();
    $this->put("/portfolios/{$portfolio->uuid}", ['project_type_uuid' => $second->uuid, 'status' => 'inactive']);
    $this->put("/portfolios/{$portfolio->uuid}", ['status' => 'inactive']);
    $this->delete("/portfolios/{$portfolio->uuid}");
    $this->patch("/portfolios/{$portfolio->uuid}/restore");

    $entries = Activity::query()->where('log_name', 'portfolio')->orderBy('id')->get();
    $update = $entries->firstWhere('event', 'updated');

    expect($entries->pluck('event')->all())->toBe(['created', 'updated', 'deleted', 'restored'])
        ->and($entries->pluck('causer_id')->unique()->all())->toBe([$actor->id])
        ->and($update->attribute_changes['attributes'])->toMatchArray([
            'status' => 'inactive',
            'project_type_id' => $second->id,
        ])
        ->and($update->attribute_changes['old']['status'])->toBe('active');
});

it('deletes and restores in bulk, skipping rows already in that state', function (): void {
    $portfolios = Portfolio::factory()->count(3)->create();
    $uuids = $portfolios->pluck('uuid')->all();
    $portfolios->first()->delete();
    $this->actingAs(portfolioActor());

    $this->from('/portfolios')->post('/portfolios/bulk-delete', ['uuids' => $uuids])
        ->assertRedirect('/portfolios')
        ->assertSessionHas('status', '2 portfolios deleted.');
    expect(Portfolio::query()->count())->toBe(0);

    $this->post('/portfolios/bulk-restore', ['uuids' => $uuids])
        ->assertSessionHas('status', '3 portfolios restored.');
    expect(Portfolio::query()->count())->toBe(3);
});

it('caps and validates a bulk selection', function (): void {
    $this->actingAs(portfolioActor());
    $tooMany = array_map(static fn (): string => (string) Str::uuid7(), range(1, 501));

    $this->postJson('/portfolios/bulk-delete', ['uuids' => []])->assertJsonValidationErrors('uuids');
    $this->postJson('/portfolios/bulk-delete', ['uuids' => ['1']])->assertJsonValidationErrors('uuids.0');
    $this->postJson('/portfolios/bulk-restore', ['uuids' => $tooMany])->assertJsonValidationErrors('uuids');
});

it('keeps the images of a deleted portfolio so a restore is whole', function (): void {
    $portfolio = Portfolio::factory()->create();
    PortfolioImage::factory()->count(2)->sequence(['position' => 0], ['position' => 1])->create(['portfolio_id' => $portfolio->id]);
    $this->actingAs(portfolioActor());

    $this->delete("/portfolios/{$portfolio->uuid}");
    $this->patch("/portfolios/{$portfolio->uuid}/restore");

    expect(PortfolioImage::query()->where('portfolio_id', $portfolio->id)->count())->toBe(2);
});

it('searches every word and treats wildcards literally', function (): void {
    Portfolio::factory()->create(['title' => 'Qxflood house', 'description' => 'Heavy extraction']);
    Portfolio::factory()->create(['title' => 'Qxflood office', 'description' => null]);
    $this->actingAs(portfolioActor());

    expect(portfolioTitles('?search=qxflood+heavy'))->toBe(['Qxflood house'])
        ->and(portfolioTitles('?search=qxflood+office'))->toBe(['Qxflood office'])
        ->and(portfolioTitles('?search=%25'))->toBe([]);
});

it('combines the status, project type, trash and sort filters', function (): void {
    $mould = ProjectType::factory()->create();
    $water = ProjectType::factory()->create();
    Portfolio::factory()->for($mould, 'projectType')->create(['title' => 'Qxa']);
    Portfolio::factory()->for($mould, 'projectType')->inactive()->create(['title' => 'Qxb']);
    Portfolio::factory()->for($water, 'projectType')->create(['title' => 'Qxc']);
    Portfolio::factory()->for($mould, 'projectType')->create(['title' => 'Qxdeleted'])->delete();
    $this->actingAs(portfolioActor());

    expect(portfolioTitles())->toBe(['Qxa', 'Qxb', 'Qxc'])
        ->and(portfolioTitles('?sort=-title'))->toBe(['Qxc', 'Qxb', 'Qxa'])
        ->and(portfolioTitles('?status=inactive'))->toBe(['Qxb'])
        ->and(portfolioTitles("?filter[project_type]={$mould->uuid}"))->toBe(['Qxa', 'Qxb'])
        ->and(portfolioTitles("?project_type={$mould->uuid}&status=active"))->toBe(['Qxa'])
        ->and(portfolioTitles("?project_type={$mould->uuid}&trashed=1"))->toBe(['Qxdeleted']);

    $this->get('/portfolios?per_page=1&page=2')
        ->assertInertia(fn (Assert $page) => $page
            ->where('portfolios.per_page', 1)
            ->where('portfolios.current_page', 2)
            ->where('portfolios.total', 3)
            ->where('portfolios.data.0.title', 'Qxb'));

    $this->getJson('/portfolios?sort=id')->assertJsonValidationErrors('sort');
    $this->getJson('/portfolios?status=published')->assertJsonValidationErrors('status');
    $this->getJson('/portfolios?project_type=1')->assertJsonValidationErrors('project_type');
    $this->getJson('/portfolios?per_page=101')->assertJsonValidationErrors('per_page');
});

it('filters by a creation date range that includes both end days', function (): void {
    Portfolio::factory()->create(['title' => 'Qxbefore', 'created_at' => '2026-03-09 23:59:59']);
    Portfolio::factory()->create(['title' => 'Qxfirst', 'created_at' => '2026-03-10 00:00:00']);
    Portfolio::factory()->create(['title' => 'Qxlast', 'created_at' => '2026-03-12 23:59:59']);
    Portfolio::factory()->create(['title' => 'Qxafter', 'created_at' => '2026-03-13 00:00:00']);
    $this->actingAs(portfolioActor());

    expect(portfolioTitles('?created_from=2026-03-10&created_to=2026-03-12'))->toBe(['Qxfirst', 'Qxlast'])
        ->and(portfolioTitles('?created_from=2026-03-12'))->toBe(['Qxafter', 'Qxlast'])
        ->and(portfolioTitles('?created_to=2026-03-10'))->toBe(['Qxbefore', 'Qxfirst'])
        ->and(portfolioTitles('?created_from=2026-03-12&created_to=2026-03-12'))->toBe(['Qxlast']);

    $this->getJson('/portfolios?created_from=2026-03-12&created_to=2026-03-10')->assertJsonValidationErrors('created_to');
    $this->getJson('/portfolios?created_from=10/03/2026')->assertJsonValidationErrors('created_from');
});

it('lists the cover image and the count, with the same queries for one row as for a full page', function (): void {
    $this->actingAs(portfolioActor());

    $seed = static function (int $count): void {
        Portfolio::factory()->count($count)->create()->each(static function (Portfolio $portfolio): void {
            PortfolioImage::factory()->create(['portfolio_id' => $portfolio->id, 'position' => 1, 'path' => 'portfolios/second.webp']);
            PortfolioImage::factory()->create(['portfolio_id' => $portfolio->id, 'position' => 0, 'path' => 'portfolios/first.webp']);
        });
    };

    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/portfolios?per_page=100')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $seed(1);
    $countQueries(); // warms the permission cache, which is not what is measured
    $one = $countQueries();

    $seed(20);

    expect($countQueries())->toBe($one);

    $this->get('/portfolios?per_page=1')
        ->assertInertia(fn (Assert $page) => $page
            ->where('portfolios.data.0.images_count', 2)
            ->where('portfolios.data.0.cover_url', fn (string $url): bool => str_ends_with($url, 'portfolios/first.webp')));
});
