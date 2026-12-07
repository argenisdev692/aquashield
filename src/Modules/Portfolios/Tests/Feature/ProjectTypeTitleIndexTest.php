<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Actions\SaveProjectTypeAction;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;

uses(RefreshDatabase::class);

const PROJECT_TYPE_TITLE_INDEX = 'project_types_category_lower_title_unique';
const PROJECT_TYPE_TITLE_MIGRATION = '2026_12_07_100000_add_case_insensitive_title_index_to_project_types_table.php';

it('refuses a title that differs only in case inside one category, whatever wrote it', function (): void {
    $category = ServiceCategory::factory()->create();
    $other = ServiceCategory::factory()->create();
    ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'Qxrepair']);

    // The validation rule is bypassed on purpose: this is the race it cannot see.
    expect(fn () => ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'QXREPAIR']))
        ->toThrow(UniqueConstraintViolationException::class);

    ProjectType::factory()->for($other, 'serviceCategory')->create(['title' => 'QXREPAIR']);

    expect(ProjectType::query()->count())->toBe(2);
});

it('turns the lost race into the usual validation error on the title', function (): void {
    $category = ServiceCategory::factory()->create();
    ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'Qxrace']);
    $actor = User::factory()->create();

    try {
        app(SaveProjectTypeAction::class)->execute(
            ['service_category_uuid' => $category->uuid, 'title' => 'QXRACE'],
            $actor->id,
        );
        $this->fail('The duplicate title was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('title');
    }

    expect(ProjectType::query()->count())->toBe(1);
});

it('refuses to build the index over existing duplicates and names them', function (): void {
    Schema::table('project_types', static function ($table): void {
        $table->dropIndex(PROJECT_TYPE_TITLE_INDEX);
    });
    $category = ServiceCategory::factory()->create();
    ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'Qxdup']);
    ProjectType::factory()->for($category, 'serviceCategory')->create(['title' => 'QXDUP']);

    $migration = require database_path('migrations/'.PROJECT_TYPE_TITLE_MIGRATION);

    expect(fn () => $migration->up())
        ->toThrow(RuntimeException::class, "category #{$category->id} \"qxdup\" x2");
    expect(DB::table('project_types')->count())->toBe(2);
});
