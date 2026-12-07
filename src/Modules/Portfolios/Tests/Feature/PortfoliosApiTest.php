<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\PortfolioImage;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2');
});

/** @param list<PermissionName> $permissions */
function portfoliosApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function portfoliosApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => preg_match(
            '/^(VIEW_ANY|VIEW|CREATE|UPDATE|DELETE|RESTORE|BULK_DELETE|BULK_RESTORE)_(PORTFOLIO|PROJECT_TYPE)$/',
            $permission->value,
        ) === 1,
    ));
}

dataset('portfolios api routes', [
    'project types index' => ['GET', '/api/project-types', PermissionName::ViewAnyProjectType],
    'project types store' => ['POST', '/api/project-types', PermissionName::CreateProjectType],
    'project types bulk delete' => ['POST', '/api/project-types/bulk-delete', PermissionName::BulkDeleteProjectType],
    'project types bulk restore' => ['POST', '/api/project-types/bulk-restore', PermissionName::BulkRestoreProjectType],
    'project types show' => ['GET', '/api/project-types/{type}', PermissionName::ViewProjectType],
    'project types update' => ['PUT', '/api/project-types/{type}', PermissionName::UpdateProjectType],
    'project types patch' => ['PATCH', '/api/project-types/{type}', PermissionName::UpdateProjectType],
    'project types destroy' => ['DELETE', '/api/project-types/{type}', PermissionName::DeleteProjectType],
    'project types restore' => ['POST', '/api/project-types/{type}/restore', PermissionName::RestoreProjectType],
    'portfolios index' => ['GET', '/api/portfolios', PermissionName::ViewAnyPortfolio],
    'portfolios store' => ['POST', '/api/portfolios', PermissionName::CreatePortfolio],
    'portfolios bulk delete' => ['POST', '/api/portfolios/bulk-delete', PermissionName::BulkDeletePortfolio],
    'portfolios bulk restore' => ['POST', '/api/portfolios/bulk-restore', PermissionName::BulkRestorePortfolio],
    'portfolios show' => ['GET', '/api/portfolios/{portfolio}', PermissionName::ViewPortfolio],
    'portfolios update' => ['PUT', '/api/portfolios/{portfolio}', PermissionName::UpdatePortfolio],
    'portfolios patch' => ['PATCH', '/api/portfolios/{portfolio}', PermissionName::UpdatePortfolio],
    'portfolios destroy' => ['DELETE', '/api/portfolios/{portfolio}', PermissionName::DeletePortfolio],
    'portfolios restore' => ['POST', '/api/portfolios/{portfolio}/restore', PermissionName::RestorePortfolio],
    'images store' => ['POST', '/api/portfolios/{portfolio}/images', PermissionName::UpdatePortfolio],
    'images reorder' => ['PUT', '/api/portfolios/{portfolio}/images/order', PermissionName::UpdatePortfolio],
    'images destroy' => ['DELETE', '/api/portfolios/{portfolio}/images/0198f000-0000-7000-8000-000000000000', PermissionName::UpdatePortfolio],
]);

/** Fills the `{type}` and `{portfolio}` placeholders with real uuids. */
function portfoliosApiUri(string $uri): string
{
    return str_replace(
        ['{type}', '{portfolio}'],
        [ProjectType::factory()->create()->uuid, Portfolio::factory()->create()->uuid],
        $uri,
    );
}

it('rejects guests on the API', function (string $method, string $uri): void {
    $this->json($method, portfoliosApiUri($uri))->assertUnauthorized();
})->with('portfolios api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(portfoliosApiUser(array_values(array_filter(
        portfoliosApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));

    $this->json($method, portfoliosApiUri($uri))->assertForbidden();
})->with('portfolios api routes');

it('runs the project type lifecycle over the API', function (): void {
    Sanctum::actingAs($actor = portfoliosApiUser(portfoliosApiPermissions()));
    $category = ServiceCategory::factory()->create();

    $uuid = $this->postJson('/api/project-types', [
        'service_category_uuid' => $category->uuid,
        'title' => 'Qxalpha',
    ])
        ->assertCreated()
        ->assertJsonPath('data.title', 'Qxalpha')
        ->assertJsonPath('data.service_category_uuid', $category->uuid)
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    expect(ProjectType::query()->where('uuid', $uuid)->value('user_id'))->toBe($actor->id);

    $this->getJson('/api/project-types?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/project-types/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/project-types/{$uuid}", ['description' => 'Dry out'])
        ->assertOk()
        ->assertJsonPath('data.description', 'Dry out')
        ->assertJsonPath('data.title', 'Qxalpha');
    $this->putJson("/api/project-types/{$uuid}", ['title' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Qxbeta');

    $this->deleteJson("/api/project-types/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/project-types/{$uuid}")->assertNotFound();
    $this->getJson('/api/project-types?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/project-types/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/project-types/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/project-types/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('protects a project type that still has portfolios on the API', function (): void {
    Sanctum::actingAs(portfoliosApiUser(portfoliosApiPermissions()));
    $type = ProjectType::factory()->create(['title' => 'Qxbusy']);
    Portfolio::factory()->create(['project_type_id' => $type->id]);

    $this->deleteJson("/api/project-types/{$type->uuid}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uuids' => 'Qxbusy (1)']);
    $this->postJson('/api/project-types/bulk-delete', ['uuids' => [$type->uuid]])->assertUnprocessable();

    $this->assertNotSoftDeleted($type);
});

it('runs the portfolio lifecycle over the API, with images', function (): void {
    Sanctum::actingAs(portfoliosApiUser([...portfoliosApiPermissions()]));
    $type = ProjectType::factory()->create();

    $response = $this->post('/api/portfolios', [
        'title' => 'Qxalpha',
        'project_type_uuid' => $type->uuid,
        'images' => [UploadedFile::fake()->image('one.png', 100, 100)],
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.title', 'Qxalpha')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.project_type_uuid', $type->uuid)
        ->assertJsonPath('data.images_count', 1)
        ->assertJsonCount(1, 'images')
        ->assertJsonMissingPath('data.id')
        ->assertJsonMissingPath('images.0.path');
    $uuid = $response->json('data.uuid');

    $this->getJson('/api/portfolios?search=qxal&status=active')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/portfolios/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/portfolios/{$uuid}", ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive')
        ->assertJsonPath('data.title', 'Qxalpha')
        ->assertJsonCount(1, 'images');

    $second = $this->post("/api/portfolios/{$uuid}/images", [
        'images' => [UploadedFile::fake()->image('two.png', 100, 100)],
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonCount(2, 'images');
    $order = array_reverse(array_column($second->json('images'), 'uuid'));

    $this->putJson("/api/portfolios/{$uuid}/images/order", ['order' => $order])
        ->assertOk()
        ->assertJsonPath('images.0.uuid', $order[0])
        ->assertJsonPath('images.0.position', 0);
    $this->deleteJson("/api/portfolios/{$uuid}/images/{$order[0]}")->assertNoContent();
    $this->deleteJson("/api/portfolios/{$uuid}/images/{$order[0]}")->assertNotFound();
    expect(PortfolioImage::query()->count())->toBe(1);

    $this->deleteJson("/api/portfolios/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/portfolios/{$uuid}")->assertNotFound();
    $this->postJson("/api/portfolios/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/portfolios/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/portfolios/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(portfoliosApiUser(portfoliosApiPermissions()));
    $unknown = '0198f000-0000-7000-8000-000000000000';

    $this->postJson('/api/project-types', [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'service_category_uuid']);
    $this->postJson('/api/portfolios', [])->assertUnprocessable()->assertJsonValidationErrors(['title']);
    foreach (['project-types', 'portfolios'] as $resource) {
        $this->getJson("/api/{$resource}/{$unknown}")->assertNotFound();
        $this->putJson("/api/{$resource}/{$unknown}", [])->assertNotFound();
        $this->postJson("/api/{$resource}/{$unknown}/restore")->assertNotFound();
    }
    $this->getJson('/api/portfolios/not-a-uuid')->assertNotFound();
});

it('lists the options for anyone who can view, create or update', function (
    string $uri,
    PermissionName $permission,
): void {
    ServiceCategory::factory()->create(['category' => 'Qxcategory']);
    Sanctum::actingAs(portfoliosApiUser([$permission]));

    $this->getJson($uri)->assertOk()->assertJsonIsArray();
})->with([
    'service categories for view' => ['/api/project-types/service-categories', PermissionName::ViewAnyProjectType],
    'service categories for create' => ['/api/project-types/service-categories', PermissionName::CreateProjectType],
    'service categories for update' => ['/api/project-types/service-categories', PermissionName::UpdateProjectType],
    'project types for view' => ['/api/portfolios/project-types', PermissionName::ViewAnyPortfolio],
    'project types for create' => ['/api/portfolios/project-types', PermissionName::CreatePortfolio],
    'project types for update' => ['/api/portfolios/project-types', PermissionName::UpdatePortfolio],
]);

it('keeps the options from guests and from unrelated permissions', function (): void {
    $this->getJson('/api/project-types/service-categories')->assertUnauthorized();
    $this->getJson('/api/portfolios/project-types')->assertUnauthorized();

    Sanctum::actingAs(portfoliosApiUser([PermissionName::DeleteProjectType, PermissionName::DeletePortfolio]));
    $this->getJson('/api/project-types/service-categories')->assertForbidden();
    $this->getJson('/api/portfolios/project-types')->assertForbidden();
});

it('labels a project type with its service category', function (): void {
    $category = ServiceCategory::factory()->create(['category' => 'Qxrestoration']);
    $type = ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'Qxmould']);
    Sanctum::actingAs(portfoliosApiUser([PermissionName::ViewAnyPortfolio]));

    $this->getJson('/api/portfolios/project-types')
        ->assertOk()
        ->assertExactJson([['value' => $type->uuid, 'label' => 'Qxrestoration — Qxmould']]);
});
