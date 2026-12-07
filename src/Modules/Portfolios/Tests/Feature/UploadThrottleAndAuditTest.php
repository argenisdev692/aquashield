<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Portfolios\Actions\SaveProjectTypeAction;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function uploadBudgetUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

it('limits uploads to 20 a minute per user, and leaves the rest of the API alone', function (): void {
    $portfolio = Portfolio::factory()->create();
    $permissions = [PermissionName::UpdatePortfolio, PermissionName::ViewAnyPortfolio];
    $uploader = uploadBudgetUser($permissions);
    $colleague = uploadBudgetUser($permissions);
    $uri = "/api/portfolios/{$portfolio->uuid}/images";

    Sanctum::actingAs($uploader);

    // No files: each attempt is refused by validation, but it still spends the budget.
    foreach (range(1, 20) as $attempt) {
        $this->postJson($uri)->assertUnprocessable();
    }

    $this->postJson($uri)->assertTooManyRequests();
    $this->getJson('/api/portfolios')->assertOk();

    // The budget is per user, not shared by everyone.
    Sanctum::actingAs($colleague);
    $this->postJson($uri)->assertUnprocessable();
});

it('writes the audit entry in the same transaction as the record', function (): void {
    // A buffered log is flushed after the response, outside the transaction.
    expect(config('activitylog.buffer.enabled'))->toBeFalse();

    $category = ServiceCategory::factory()->create();
    $actor = User::factory()->create();

    DB::beginTransaction();
    app(SaveProjectTypeAction::class)->execute(
        ['service_category_uuid' => $category->uuid, 'title' => 'Qxaudit'],
        $actor->id,
    );

    expect(ProjectType::query()->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'project-type')->count())->toBe(1);

    DB::rollBack();

    expect(ProjectType::query()->count())->toBe(0)
        ->and(Activity::query()->where('log_name', 'project-type')->count())->toBe(0);
});
