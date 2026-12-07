<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    // The test environment has no compiled Vite manifest, so no page entry can be resolved.
    $this->withoutVite();
});

/** @return list<PermissionName> */
function projectTypePermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => preg_match(
            '/^(VIEW_ANY|VIEW|CREATE|UPDATE|DELETE|RESTORE|BULK_DELETE|BULK_RESTORE)_PROJECT_TYPE$/',
            $permission->value,
        ) === 1,
    ));
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function projectTypeActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? projectTypePermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function projectTypeTitles(string $query = ''): array
{
    $titles = [];

    test()->get('/project-types'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$titles): void {
            $page->component('ProjectTypes/Index', false);
            $titles = array_column($page->toArray()['props']['projectTypes']['data'], 'title');
        });

    return $titles;
}

dataset('project type routes', [
    'index' => ['GET', '/project-types', PermissionName::ViewAnyProjectType],
    'create' => ['GET', '/project-types/create', PermissionName::CreateProjectType],
    'store' => ['POST', '/project-types', PermissionName::CreateProjectType],
    'bulk delete' => ['POST', '/project-types/bulk-delete', PermissionName::BulkDeleteProjectType],
    'bulk restore' => ['POST', '/project-types/bulk-restore', PermissionName::BulkRestoreProjectType],
    'show' => ['GET', '/project-types/{uuid}', PermissionName::ViewProjectType],
    'edit' => ['GET', '/project-types/{uuid}/edit', PermissionName::UpdateProjectType],
    'update' => ['PUT', '/project-types/{uuid}', PermissionName::UpdateProjectType],
    'destroy' => ['DELETE', '/project-types/{uuid}', PermissionName::DeleteProjectType],
    'restore' => ['PATCH', '/project-types/{uuid}/restore', PermissionName::RestoreProjectType],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', ProjectType::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('project type routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        projectTypePermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $type = ProjectType::factory()->create();

    $this->actingAs(projectTypeActor($others))
        ->json($method, str_replace('{uuid}', $type->uuid, $uri), ['uuids' => [$type->uuid]])
        ->assertForbidden();

    expect(ProjectType::query()->count())->toBe(1);
})->with('project type routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(projectTypeActor());
    $unknown = '/project-types/0198f000-0000-7000-8000-000000000000';

    $this->get('/project-types/1')->assertNotFound();
    $this->get($unknown)->assertNotFound();
    $this->get("{$unknown}/edit")->assertNotFound();
    $this->put($unknown, [])->assertNotFound();
    $this->delete($unknown)->assertNotFound();
    $this->patch("{$unknown}/restore")->assertNotFound();
});

it('creates a project type with a canonical title and ignores server-owned fields', function (): void {
    $category = ServiceCategory::factory()->create();
    $actor = projectTypeActor();

    $response = $this->actingAs($actor)->post('/project-types', [
        'service_category_uuid' => $category->uuid,
        'title' => '  Qxwater    damage ',
        'description' => 'Extraction and drying.',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => 999,
        'service_category_id' => 999,
    ]);

    $type = ProjectType::query()->sole();
    $response->assertRedirect("/project-types/{$type->uuid}");

    expect($type->title)->toBe('Qxwater damage')
        ->and($type->service_category_id)->toBe($category->id)
        ->and($type->user_id)->toBe($actor->id)
        ->and($type->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000');
});

it('exposes the project type without any numeric id and with its category', function (): void {
    $category = ServiceCategory::factory()->create(['category' => 'Qxrestoration']);
    $type = ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'Qxmould']);

    $this->actingAs(projectTypeActor())
        ->get("/project-types/{$type->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProjectTypes/Show', false)
            ->where('projectType.data.title', 'Qxmould')
            ->where('projectType.data.service_category_uuid', $category->uuid)
            ->where('projectType.data.service_category_name', 'Qxrestoration')
            ->missing('projectType.data.id')
            ->missing('projectType.data.user_id')
            ->missing('projectType.data.service_category_id'));
});

it('offers the active service categories to the form', function (): void {
    ServiceCategory::factory()->create(['category' => 'Qxbeta']);
    ServiceCategory::factory()->create(['category' => 'Qxalpha']);
    ServiceCategory::factory()->create(['category' => 'Qxgone'])->delete();

    $this->actingAs(projectTypeActor())
        ->get('/project-types/create')
        ->assertInertia(fn (Assert $page) => $page
            ->component('ProjectTypes/Create', false)
            ->has('serviceCategories', 2)
            ->where('serviceCategories.0.label', 'Qxalpha')
            ->where('serviceCategories.1.label', 'Qxbeta'));
});

it('rejects invalid input', function (array $payload, string $field): void {
    $valid = [
        'service_category_uuid' => ServiceCategory::factory()->create()->uuid,
        'title' => 'Qxvalid',
    ];

    $this->actingAs(projectTypeActor())
        ->postJson('/project-types', [...$valid, ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(ProjectType::query()->count())->toBe(0);
})->with([
    'no title' => [['title' => ''], 'title'],
    'title too long' => [['title' => str_repeat('a', 256)], 'title'],
    'no category' => [['service_category_uuid' => null], 'service_category_uuid'],
    'category not a uuid' => [['service_category_uuid' => '1'], 'service_category_uuid'],
    'unknown category' => [['service_category_uuid' => '0198f000-0000-7000-8000-000000000000'], 'service_category_uuid'],
    'description too long' => [['description' => str_repeat('a', 5001)], 'description'],
]);

it('refuses a deleted service category on create and on update', function (): void {
    $deleted = ServiceCategory::factory()->create();
    $deleted->delete();
    $type = ProjectType::factory()->create();
    $this->actingAs(projectTypeActor());

    $this->postJson('/project-types', ['service_category_uuid' => $deleted->uuid, 'title' => 'Qxnew'])
        ->assertJsonValidationErrors('service_category_uuid');
    $this->putJson("/project-types/{$type->uuid}", ['service_category_uuid' => $deleted->uuid])
        ->assertJsonValidationErrors('service_category_uuid');

    expect(ProjectType::query()->sole()->service_category_id)->toBe($type->service_category_id);
});

it('keeps a title unique within its service category, deleted records included', function (): void {
    $category = ServiceCategory::factory()->create();
    $other = ServiceCategory::factory()->create();
    $existing = ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'Qxrepair']);
    $this->actingAs(projectTypeActor());

    $this->postJson('/project-types', ['service_category_uuid' => $category->uuid, 'title' => '  QXREPAIR '])
        ->assertJsonValidationErrors('title');

    $this->postJson('/project-types', ['service_category_uuid' => $other->uuid, 'title' => 'Qxrepair'])
        ->assertRedirect();

    $existing->delete();
    $this->postJson('/project-types', ['service_category_uuid' => $category->uuid, 'title' => 'Qxrepair'])
        ->assertJsonValidationErrors('title');

    expect(ProjectType::query()->withTrashed()->count())->toBe(2);
});

it('lets a record keep its own title, and refuses a move onto a taken title', function (): void {
    $category = ServiceCategory::factory()->create();
    $other = ServiceCategory::factory()->create();
    $type = ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'Qxsame']);
    ProjectType::factory()->for($other, 'serviceCategory')->create(['title' => 'Qxsame']);
    $this->actingAs(projectTypeActor());

    $this->put("/project-types/{$type->uuid}", ['title' => 'Qxsame', 'description' => 'Changed'])
        ->assertRedirect("/project-types/{$type->uuid}");
    expect($type->refresh()->description)->toBe('Changed');

    // Only the category is sent: the title rule does not run, the unique index decides.
    $this->putJson("/project-types/{$type->uuid}", ['service_category_uuid' => $other->uuid])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');
    expect($type->refresh()->service_category_id)->toBe($category->id);
});

it('updates only what was sent and keeps a project type editable after its category was deleted', function (): void {
    $type = ProjectType::factory()->create(['title' => 'Qxold', 'description' => 'Keep']);
    $type->serviceCategory->delete();

    $this->actingAs(projectTypeActor())
        ->put("/project-types/{$type->uuid}", ['title' => 'Qxnew'])
        ->assertRedirect("/project-types/{$type->uuid}");

    $type->refresh();

    expect($type->title)->toBe('Qxnew')->and($type->description)->toBe('Keep');

    $this->get("/project-types/{$type->uuid}")
        ->assertInertia(fn (Assert $page) => $page->has('projectType.data.service_category_name'));
});

it('refuses to delete a project type with an active portfolio and names it', function (): void {
    $type = ProjectType::factory()->create(['title' => 'Qxmould']);
    Portfolio::factory()->count(2)->create(['project_type_id' => $type->id]);
    $this->actingAs(projectTypeActor());

    $this->deleteJson("/project-types/{$type->uuid}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uuids' => 'Qxmould (2)']);

    $this->assertNotSoftDeleted($type);
});

it('refuses a whole bulk delete when one project type is in use, and deletes once its portfolios are gone', function (): void {
    $used = ProjectType::factory()->create();
    $empty = ProjectType::factory()->create();
    $portfolio = Portfolio::factory()->create(['project_type_id' => $used->id]);
    $this->actingAs(projectTypeActor());

    $this->postJson('/project-types/bulk-delete', ['uuids' => [$used->uuid, $empty->uuid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');

    $this->assertNotSoftDeleted($used);
    $this->assertNotSoftDeleted($empty);

    $portfolio->delete();
    $this->delete("/project-types/{$used->uuid}")->assertRedirect()->assertSessionHasNoErrors();

    $this->assertSoftDeleted($used);
});

it('refuses to restore a project type into a deleted service category', function (): void {
    $type = ProjectType::factory()->create();
    $type->delete();
    $type->serviceCategory->delete();
    $this->actingAs(projectTypeActor());

    $this->patchJson("/project-types/{$type->uuid}/restore")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');
    $this->postJson('/project-types/bulk-restore', ['uuids' => [$type->uuid]])
        ->assertUnprocessable();

    $this->assertSoftDeleted($type);

    $type->serviceCategory->restore();
    $this->patch("/project-types/{$type->uuid}/restore")->assertRedirect();

    $this->assertNotSoftDeleted($type);
});

it('audits creation, a change, deletion and restoration', function (): void {
    $actor = projectTypeActor();
    $first = ServiceCategory::factory()->create();
    $second = ServiceCategory::factory()->create();
    $this->actingAs($actor);

    $this->post('/project-types', ['service_category_uuid' => $first->uuid, 'title' => 'Qxaudit']);
    $type = ProjectType::query()->sole();
    $this->put("/project-types/{$type->uuid}", ['service_category_uuid' => $second->uuid, 'title' => 'Qxaudit two']);
    $this->put("/project-types/{$type->uuid}", ['title' => 'Qxaudit two']);
    $this->delete("/project-types/{$type->uuid}");
    $this->patch("/project-types/{$type->uuid}/restore");

    $entries = Activity::query()->where('log_name', 'project-type')->orderBy('id')->get();
    $update = $entries->firstWhere('event', 'updated');

    expect($entries->pluck('event')->all())->toBe(['created', 'updated', 'deleted', 'restored'])
        ->and($entries->pluck('causer_id')->unique()->all())->toBe([$actor->id])
        ->and($update->attribute_changes['attributes'])->toMatchArray([
            'title' => 'Qxaudit two',
            'service_category_id' => $second->id,
        ]);
});

it('deletes and restores in bulk, skipping rows already in that state', function (): void {
    $types = ProjectType::factory()->count(3)->create();
    $uuids = $types->pluck('uuid')->all();
    $types->first()->delete();
    $this->actingAs(projectTypeActor());

    $this->from('/project-types')->post('/project-types/bulk-delete', ['uuids' => $uuids])
        ->assertRedirect('/project-types')
        ->assertSessionHas('status', '2 project types deleted.');
    expect(ProjectType::query()->count())->toBe(0);

    $this->post('/project-types/bulk-restore', ['uuids' => $uuids])
        ->assertSessionHas('status', '3 project types restored.');
    expect(ProjectType::query()->count())->toBe(3);
});

it('caps and validates a bulk selection', function (): void {
    $this->actingAs(projectTypeActor());
    $tooMany = array_map(static fn (): string => (string) Str::uuid7(), range(1, 501));

    $this->postJson('/project-types/bulk-delete', ['uuids' => []])->assertJsonValidationErrors('uuids');
    $this->postJson('/project-types/bulk-delete', ['uuids' => ['1']])->assertJsonValidationErrors('uuids.0');
    $this->postJson('/project-types/bulk-restore', ['uuids' => $tooMany])->assertJsonValidationErrors('uuids');
});

it('searches every word and treats wildcards literally', function (): void {
    ProjectType::factory()->create(['title' => 'Qxwater loss', 'description' => 'Heavy extraction']);
    ProjectType::factory()->create(['title' => 'Qxwater mould', 'description' => null]);
    $this->actingAs(projectTypeActor());

    expect(projectTypeTitles('?search=qxwater+heavy'))->toBe(['Qxwater loss'])
        ->and(projectTypeTitles('?search=qxwater+mould'))->toBe(['Qxwater mould'])
        ->and(projectTypeTitles('?search=%25'))->toBe([]);
});

it('filters by service category and by trash, and sorts by an allowed column', function (): void {
    $zebra = ServiceCategory::factory()->create(['category' => 'Qxzebra']);
    $apple = ServiceCategory::factory()->create(['category' => 'Qxapple']);
    ProjectType::factory()->for($zebra, 'serviceCategory')->create(['title' => 'Qxa']);
    ProjectType::factory()->for($apple, 'serviceCategory')->create(['title' => 'Qxb']);
    ProjectType::factory()->for($zebra, 'serviceCategory')->create(['title' => 'Qxdeleted'])->delete();
    $this->actingAs(projectTypeActor());

    expect(projectTypeTitles())->toBe(['Qxa', 'Qxb'])
        ->and(projectTypeTitles('?sort=-title'))->toBe(['Qxb', 'Qxa'])
        ->and(projectTypeTitles('?sort=service_category'))->toBe(['Qxb', 'Qxa'])
        ->and(projectTypeTitles('?sort=-service_category'))->toBe(['Qxa', 'Qxb'])
        ->and(projectTypeTitles("?filter[service_category]={$zebra->uuid}"))->toBe(['Qxa'])
        ->and(projectTypeTitles("?service_category={$zebra->uuid}&trashed=1"))->toBe(['Qxdeleted']);

    $this->get('/project-types?per_page=1&page=2')
        ->assertInertia(fn (Assert $page) => $page
            ->where('projectTypes.per_page', 1)
            ->where('projectTypes.current_page', 2)
            ->where('projectTypes.total', 2)
            ->where('projectTypes.data.0.title', 'Qxb'));

    $this->getJson('/project-types?sort=id')->assertJsonValidationErrors('sort');
    $this->getJson('/project-types?service_category=1')->assertJsonValidationErrors('service_category');
    $this->getJson('/project-types?per_page=101')->assertJsonValidationErrors('per_page');
});
