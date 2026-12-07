<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function serviceCategoryRuleActor(): User
{
    $user = User::factory()->create();

    foreach ([PermissionName::DeleteServiceCategory, PermissionName::BulkDeleteServiceCategory] as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @param string $base '' for the web, '/api' for Sanctum */
function serviceCategoryRuleSignIn(string $base): void
{
    test()->actingAs(serviceCategoryRuleActor(), $base === '' ? 'web' : 'sanctum');
}

/** The web answers a delete with a redirect back, the API with 200 or 204. */
function serviceCategoryRuleDone(TestResponse $response): void
{
    expect($response->isSuccessful() || $response->isRedirection())
        ->toBeTrue("Expected a success or a redirect, got {$response->getStatusCode()}.");
}

dataset('service category rule transports', ['web' => '', 'api' => '/api']);

it('refuses to delete a category with an active project type and names it', function (string $base): void {
    serviceCategoryRuleSignIn($base);
    $category = ServiceCategory::factory()->create(['category' => 'Qxrestoration']);
    ProjectType::factory()->count(2)->create(['service_category_id' => $category->id]);

    $this->deleteJson("{$base}/service-categories/{$category->uuid}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uuids' => 'Qxrestoration (2)']);

    $this->assertNotSoftDeleted($category);
})->with('service category rule transports');

it('refuses a whole bulk delete when one category is in use', function (string $base): void {
    serviceCategoryRuleSignIn($base);
    $used = ServiceCategory::factory()->create();
    $empty = ServiceCategory::factory()->create();
    ProjectType::factory()->create(['service_category_id' => $used->id]);

    $this->postJson("{$base}/service-categories/bulk-delete", ['uuids' => [$used->uuid, $empty->uuid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');

    $this->assertNotSoftDeleted($used);
    $this->assertNotSoftDeleted($empty);
})->with('service category rule transports');

it('deletes a category whose project types are all deleted, and audits it', function (string $base): void {
    serviceCategoryRuleSignIn($base);
    $category = ServiceCategory::factory()->create();
    ProjectType::factory()->create(['service_category_id' => $category->id])->delete();

    serviceCategoryRuleDone($this->deleteJson("{$base}/service-categories/{$category->uuid}"));

    $this->assertSoftDeleted($category);
    expect(Activity::query()
        ->where('subject_type', $category->getMorphClass())
        ->where('subject_id', $category->id)
        ->where('event', 'deleted')
        ->exists())->toBeTrue();
})->with('service category rule transports');

it('still deletes a category that has no project type at all, singly and in bulk', function (string $base): void {
    serviceCategoryRuleSignIn($base);
    $single = ServiceCategory::factory()->create();
    $bulk = ServiceCategory::factory()->count(2)->create();

    serviceCategoryRuleDone($this->deleteJson("{$base}/service-categories/{$single->uuid}"));
    serviceCategoryRuleDone($this->postJson("{$base}/service-categories/bulk-delete", ['uuids' => $bulk->pluck('uuid')->all()]));

    expect(ServiceCategory::query()->count())->toBe(0);
})->with('service category rule transports');

it('answers 404 for an unknown category and skips one already deleted', function (string $base): void {
    serviceCategoryRuleSignIn($base);
    $gone = ServiceCategory::factory()->create();
    $gone->delete();

    $this->deleteJson("{$base}/service-categories/0198f000-0000-7000-8000-000000000000")->assertNotFound();
    $this->deleteJson("{$base}/service-categories/{$gone->uuid}")->assertNotFound();
})->with('service category rule transports');

it('counts only active project types in the refusal', function (): void {
    serviceCategoryRuleSignIn('');
    $category = ServiceCategory::factory()->create(['category' => 'Qxmixed']);
    ProjectType::factory()->create(['service_category_id' => $category->id]);
    ProjectType::factory()->create(['service_category_id' => $category->id])->delete();

    $this->deleteJson("/service-categories/{$category->uuid}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uuids' => 'Qxmixed (1)']);
});
