<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $user = User::factory()->create();

    foreach ([PermissionName::CreateMortgageCompany, PermissionName::UpdateMortgageCompany] as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    $this->actingAs($user);
});

it('refuses to create a verified contact without its source', function (): void {
    $this->postJson('/mortgage-companies', [
        'mortgage_company_name' => 'PNC Mortgage',
        'verified_at' => '2026-01-15',
    ])->assertUnprocessable()->assertJsonValidationErrors('verified_at');

    $this->post('/mortgage-companies', [
        'mortgage_company_name' => 'PNC Mortgage',
        'verified_at' => '2026-01-15',
        'source_url' => 'https://example.com/loss-draft',
    ])->assertRedirect();

    expect(MortgageCompany::query()->sole()->verified_at?->format('Y-m-d'))->toBe('2026-01-15');
});

it('judges a partial update on the record as it would be saved', function (): void {
    $unsourced = MortgageCompany::factory()->create(['source_url' => null, 'verified_at' => null]);
    $verified = MortgageCompany::factory()->create([
        'source_url' => 'https://example.com/claims',
        'verified_at' => '2026-01-15',
    ]);

    $this->putJson("/mortgage-companies/{$unsourced->uuid}", ['verified_at' => '2026-01-15'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('verified_at');

    $this->putJson("/mortgage-companies/{$verified->uuid}", ['source_url' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('verified_at');

    $this->put("/mortgage-companies/{$verified->uuid}", ['source_url' => null, 'verified_at' => null])
        ->assertRedirect();

    expect($verified->fresh()->verified_at)->toBeNull();
});
