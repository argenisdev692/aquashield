<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Shared\Domain\Enums\Permission as PermissionName;

/*
 * Behaviour every catalogue inherits from Shared\...\Catalog, proven once on the
 * reference module. The generated per-module suite covers the rest.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $user = User::factory()->create();

    foreach ([PermissionName::ViewAnyInsuranceCompany, PermissionName::ViewInsuranceCompany] as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    $this->actingAs($user);
});

it('matches every word across columns, a formatted phone by digits, and wildcards as text', function (): void {
    InsuranceCompany::factory()->create([
        'insurance_company_name' => 'Pekin Insurance',
        'email' => 'claims@pekin.test',
        'phone' => '+18887354611',
    ]);
    InsuranceCompany::factory()->create([
        'insurance_company_name' => 'Openly',
        'email' => 'claims@openly.test',
        'phone' => '+18888084842',
    ]);

    $names = static fn (string $term): array => InsuranceCompany::query()
        ->search($term)
        ->orderBy('insurance_company_name')
        ->pluck('insurance_company_name')
        ->all();

    expect($names('pekin claims'))->toBe(['Pekin Insurance'])
        ->and($names('(888) 808-4842'))->toBe(['Openly'])
        ->and($names('%'))->toBe([])
        ->and($names('_'))->toBe([]);
});

it('reports a duplicate caught only by the unique index as a validation error', function (): void {
    InsuranceCompany::factory()->create(['insurance_company_name' => 'Openly']);

    expect(fn () => (new InsuranceCompany)->saveUnique(['insurance_company_name' => 'Openly']))
        ->toThrow(ValidationException::class);
});

it('rolls the write back when its audit entry cannot be stored', function (): void {
    $company = InsuranceCompany::factory()->create(['insurance_company_name' => 'Openly']);
    $auditModel = config('activitylog.activity_model');
    $auditModel::creating(static fn () => throw new RuntimeException('audit store down'));

    expect(fn () => (new InsuranceCompany)->saveUnique(['insurance_company_name' => 'Andover']))
        ->toThrow(RuntimeException::class)
        ->and(fn () => $company->saveUnique(['insurance_company_name' => 'Chase']))
        ->toThrow(RuntimeException::class)
        ->and(InsuranceCompany::query()->pluck('insurance_company_name')->all())->toBe(['Openly']);
});

it('shows a deleted record with its author and offers no action the reader lacks', function (): void {
    $author = User::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
    $company = InsuranceCompany::factory()->create(['user_id' => $author->id]);
    $company->delete();

    $this->get("/insurance-companies/{$company->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('InsuranceCompanies/Show', false)
            ->where('company.data.created_by', 'Ada Lovelace')
            ->whereNot('company.data.deleted_at', null)
            ->missing('company.data.id')
            ->missing('company.data.user_id')
            ->where('canRestore', false)
            ->where('canDelete', false)
            ->where('canUpdate', false));
});
