<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Modules\Claims\Models\Claim;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Modules\PublicCompanies\Models\PublicCompany;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Support\ExportLimit;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/claim-helpers.php';

uses(RefreshDatabase::class);

it('rejects unauthenticated calls with 401', function (string $method, string $uri): void {
    $claim = Claim::factory()->create();

    $this->json($method, str_replace('{claim}', $claim->uuid, $uri))->assertUnauthorized();
})->with([
    ['GET', '/api/claims'],
    ['POST', '/api/claims'],
    ['GET', '/api/claims/{claim}'],
    ['PATCH', '/api/claims/{claim}'],
    ['DELETE', '/api/claims/{claim}'],
    ['GET', '/api/claims/options/customers'],
    ['GET', '/api/claims/export/csv'],
    ['POST', '/api/claims/bulk-delete'],
    ['POST', '/api/claims/bulk-restore'],
    ['POST', '/api/claims/{claim}/restore'],
    ['POST', '/api/claims/{claim}/agreement'],
    ['GET', '/api/claims/{claim}/agreement/document'],
    ['PUT', '/api/claims/{claim}/public-adjuster'],
    ['GET', '/api/claims/{claim}/public-adjuster/document'],
]);

it('rejects a user without the permission with 403', function (string $method, string $uri): void {
    Sanctum::actingAs(claimUser([]));
    $claim = Claim::factory()->create();

    $this->json($method, str_replace('{claim}', $claim->uuid, $uri))->assertForbidden();
})->with([
    ['GET', '/api/claims'],
    ['POST', '/api/claims'],
    ['GET', '/api/claims/{claim}'],
    ['PATCH', '/api/claims/{claim}'],
    ['DELETE', '/api/claims/{claim}'],
    ['GET', '/api/claims/options/customers'],
    ['GET', '/api/claims/export/csv'],
    ['POST', '/api/claims/bulk-delete'],
    ['POST', '/api/claims/bulk-restore'],
    ['POST', '/api/claims/{claim}/restore'],
    ['POST', '/api/claims/{claim}/agreement'],
    ['GET', '/api/claims/{claim}/agreement/document'],
    ['PUT', '/api/claims/{claim}/public-adjuster'],
    ['GET', '/api/claims/{claim}/public-adjuster/document'],
]);

it('rejects an empty claim with 422', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));

    $this->postJson('/api/claims', [])->assertStatus(422)->assertJsonValidationErrors([
        'policy_number', 'type_damage_uuid', 'claim_status_uuid',
        'customer_uuid', 'customer', 'property_uuid', 'property',
    ]);
});

it('requires first name, last name, e-mail and cell phone for a new claimant', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $payload = claimPayload(['customer' => ['occupation' => 'Nurse']]);
    unset($payload['customer_uuid']);

    $this->postJson('/api/claims', $payload)->assertStatus(422)->assertJsonValidationErrors([
        'customer.first_name', 'customer.last_name', 'customer.email', 'customer.cell_phone',
    ]);
});

it('refuses an existing customer who has no cell phone', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    [$property, $owner] = claimedHome(['cell_phone' => null]);

    $this->postJson('/api/claims', claimPayload(['property_uuid' => $property->uuid, 'customer_uuid' => $owner->uuid]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['customer_uuid']);

    expect(Claim::query()->count())->toBe(0);
});

it('files a claim, registering the claimant, the property and the unlisted companies', function (): void {
    $actor = claimUser(claimPermissions(manager: false));
    Sanctum::actingAs($actor);
    $cause = CauseOfLoss::factory()->create();
    $alliance = AllianceCompany::factory()->create();
    $payload = claimPayload([
        'customer' => newClaimant(),
        'property' => ['address' => '10 Main St', 'city' => 'Houston', 'state' => 'TX', 'zip_code' => '77001'],
        'insurance_company' => ['insurance_company_name' => 'Acme Mutual', 'phone' => '(888) 555-0100'],
        'public_company' => ['public_company_name' => 'Claim Helpers'],
        'mortgage_company' => ['mortgage_company_name' => 'Loan Servicing Co'],
        'cause_of_loss_uuids' => [$cause->uuid],
        'alliances' => [['alliance_company_uuid' => $alliance->uuid, 'assignment_date' => '2026-12-01']],
        'date_of_loss' => '2026-11-30',
    ]);
    unset($payload['customer_uuid'], $payload['property_uuid']);

    $this->postJson('/api/claims', $payload)
        ->assertCreated()
        ->assertJsonPath('summary.customer.label', 'Maria Lopez')
        ->assertJsonPath('summary.referred_by.value', $actor->uuid)
        ->assertJsonPath('customer_email', 'maria.lopez@example.com')
        ->assertJsonPath('customer_cell_phone', '+17135550142')
        ->assertJsonPath('summary.insurance_company.label', 'Acme Mutual')
        ->assertJsonPath('public_company.label', 'Claim Helpers')
        ->assertJsonPath('mortgage_company.label', 'Loan Servicing Co')
        ->assertJsonPath('causes_of_loss.0.value', $cause->uuid)
        ->assertJsonPath('alliances.0.assignment_date', '2026-12-01')
        ->assertJsonMissingPath('summary.id');

    $claim = Claim::query()->firstOrFail();
    $link = CustomerProperty::query()->where('property_id', $claim->property_id)->firstOrFail();

    expect($link->customer_id)->toBe($claim->customer_id)
        ->and($link->role)->toBe(PropertyRole::Owner)
        ->and(InsuranceCompany::query()->firstOrFail()->user_id)->toBe($actor->id)
        ->and(PublicCompany::query()->count())->toBe(1)
        ->and(MortgageCompany::query()->firstOrFail()->verified_at)->toBeNull();
});

it('reuses a listed company instead of creating it twice', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $listed = InsuranceCompany::factory()->create(['insurance_company_name' => 'Acme Mutual']);

    $this->postJson('/api/claims', claimPayload([
        'insurance_company' => ['insurance_company_name' => '  acme   MUTUAL '],
    ]))->assertCreated()->assertJsonPath('summary.insurance_company.value', $listed->uuid);

    expect(InsuranceCompany::query()->count())->toBe(1);
});

it('accepts a listed company by uuid and refuses both forms at once', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $listed = PublicCompany::factory()->create();

    $this->postJson('/api/claims', claimPayload(['public_company_uuid' => $listed->uuid]))
        ->assertCreated()
        ->assertJsonPath('public_company.value', $listed->uuid);

    $this->postJson('/api/claims', claimPayload([
        'public_company_uuid' => $listed->uuid,
        'public_company' => ['public_company_name' => 'Another'],
    ]))->assertStatus(422)->assertJsonValidationErrors(['public_company_uuid']);
});

it('keeps nothing when a later step fails', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $deleted = InsuranceCompany::factory()->create(['insurance_company_name' => 'Gone Insurance']);
    $deleted->delete();
    $payload = claimPayload([
        'customer' => newClaimant(),
        'property' => ['address' => '11 Main St'],
        'insurance_company' => ['insurance_company_name' => 'Gone Insurance'],
    ]);
    unset($payload['customer_uuid'], $payload['property_uuid']);
    $customers = Customer::query()->count();
    $properties = Property::query()->count();

    $this->postJson('/api/claims', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['insurance_company.insurance_company_name']);

    expect(Customer::query()->count())->toBe($customers)
        ->and(Property::query()->count())->toBe($properties)
        ->and(Claim::query()->count())->toBe(0);
});

it('asks for a role before putting a new claimant on an existing property', function (): void {
    $actor = claimUser(claimPermissions(manager: false));
    Sanctum::actingAs($actor);
    [$property] = claimedHome();
    $property->forceFill(['created_by_id' => $actor->id])->save();
    $payload = claimPayload(['property_uuid' => $property->uuid, 'customer' => newClaimant()]);
    unset($payload['customer_uuid']);

    $this->postJson('/api/claims', $payload)->assertStatus(422)->assertJsonValidationErrors(['customer_role']);
    $this->postJson('/api/claims', [...$payload, 'customer_role' => 'owner'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['customer_role']);
    $this->postJson('/api/claims', [...$payload, 'customer_role' => 'co-owner'])->assertCreated();

    expect(CustomerProperty::query()->where('property_id', $property->id)->count())->toBe(2);
});

it('numbers every claim itself, whatever number the request carries', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));

    $this->postJson('/api/claims', claimPayload(['claim_internal_id' => 'JOB-77']))
        ->assertCreated()
        ->assertJsonPath('summary.claim_internal_id', 'AQ-000001');
});

it('continues from the last registered claim, deleted ones included', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    Claim::factory()->create(['claim_internal_id' => 'AQ-000900']);
    Claim::factory()->create(['claim_internal_id' => 'AQ-000122'])->delete();
    // Typed by hand before numbers were generated: not part of the sequence.
    Claim::factory()->create(['claim_internal_id' => 'JOB-77']);

    $this->postJson('/api/claims', claimPayload())
        ->assertCreated()
        ->assertJsonPath('summary.claim_internal_id', 'AQ-000123');
});

it('skips a number another claim already holds', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    Claim::factory()->create(['claim_internal_id' => 'AQ-000002']);
    Claim::factory()->create(['claim_internal_id' => 'AQ-000001']);

    $this->postJson('/api/claims', claimPayload())
        ->assertCreated()
        ->assertJsonPath('summary.claim_internal_id', 'AQ-000003');
});

it('dates a new claim today in the business zone and leaves the work date open', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    // Already 2027 in UTC, still New Year's Eve in Chicago.
    $this->travelTo('2027-01-01 03:00:00');

    $this->postJson('/api/claims', claimPayload(['claim_date' => '2020-01-01', 'work_date' => '2020-02-02']))
        ->assertCreated()
        ->assertJsonPath('claim_date', '2026-12-31')
        ->assertJsonPath('work_date', null);
});

it('lets an edit move both dates and never the claim number', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $created = $this->postJson('/api/claims', claimPayload())->assertCreated();

    $this->patchJson('/api/claims/'.$created->json('summary.uuid'), [
        'claim_internal_id' => 'JOB-77', 'claim_date' => '2026-12-01', 'work_date' => '2027-01-15',
    ])
        ->assertOk()
        ->assertJsonPath('summary.claim_internal_id', $created->json('summary.claim_internal_id'))
        ->assertJsonPath('claim_date', '2026-12-01')
        ->assertJsonPath('work_date', '2027-01-15');
});

it('files a claim once when the same request arrives twice', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $payload = claimPayload();

    $this->postJson('/api/claims', $payload)->assertCreated();
    $this->postJson('/api/claims', $payload)->assertStatus(422)->assertJsonValidationErrors(['claim_internal_id']);
    expect(Claim::query()->count())->toBe(1);

    $this->travel(61)->seconds();
    $this->postJson('/api/claims', $payload)->assertCreated();
});

it('lets a refused claim be sent again', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $payload = claimPayload(['type_damage_uuid' => (string) Str::uuid7()]);

    // Twice the same answer: the refusal is about the record, not about a repeat.
    $this->postJson('/api/claims', $payload)->assertStatus(422)->assertJsonValidationErrors(['type_damage_uuid']);
    $this->postJson('/api/claims', $payload)->assertStatus(422)->assertJsonValidationErrors(['type_damage_uuid']);
});

it('draws another number when a second filing took the first one', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $taken = Claim::factory()->create();
    $collided = false;
    // The other request commits between the number being drawn and the insert.
    Claim::creating(static function (Claim $claim) use ($taken, &$collided): void {
        if (! $collided) {
            $collided = true;
            $claim->claim_internal_id = $taken->claim_internal_id;
        }
    });
    $payload = claimPayload();

    $number = $this->postJson('/api/claims', $payload)->assertCreated()->json('summary.claim_internal_id');

    expect($collided)->toBeTrue()
        ->and($number)->toStartWith('AQ-')->not->toBe($taken->claim_internal_id);
});

it('limits a user without MANAGE_ALL_CLAIM to their own claims', function (): void {
    $actor = claimUser([...claimPermissions(manager: false), PermissionName::DeleteClaim, PermissionName::BulkDeleteClaim]);
    Sanctum::actingAs($actor);
    $mine = Claim::factory()->create(['user_id_ref_by' => $actor->id]);
    $theirs = Claim::factory()->create();

    $this->getJson('/api/claims')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.uuid', $mine->uuid);
    $this->getJson("/api/claims/{$theirs->uuid}")->assertForbidden();
    $this->patchJson("/api/claims/{$theirs->uuid}", ['policy_number' => ''])->assertForbidden();
    $this->deleteJson("/api/claims/{$theirs->uuid}")->assertForbidden();
    $this->postJson('/api/claims/bulk-delete', ['uuids' => [$mine->uuid, $theirs->uuid]])
        ->assertOk()
        ->assertJsonPath('affected', 1);

    expect($theirs->fresh()?->deleted_at)->toBeNull();
});

it('lets only a manager give a claim to someone else', function (): void {
    $colleague = User::factory()->create();

    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $this->postJson('/api/claims', claimPayload(['user_ref_by_uuid' => $colleague->uuid]))->assertForbidden();
    $this->getJson('/api/claims/options/assignees')->assertForbidden();

    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $this->postJson('/api/claims', claimPayload(['user_ref_by_uuid' => $colleague->uuid]))
        ->assertCreated()
        ->assertJsonPath('summary.referred_by.value', $colleague->uuid);
});

it('updates a claim and syncs its causes and alliances', function (): void {
    $actor = claimUser(claimPermissions(manager: false));
    Sanctum::actingAs($actor);
    $claim = Claim::factory()->create(['user_id_ref_by' => $actor->id]);
    $cause = CauseOfLoss::factory()->create();
    $alliance = AllianceCompany::factory()->create();

    $this->patchJson("/api/claims/{$claim->uuid}", [
        'scope_of_work' => 'Dry and repair',
        'cause_of_loss_uuids' => [$cause->uuid],
        'alliances' => [['alliance_company_uuid' => $alliance->uuid, 'assignment_date' => '2026-12-02']],
        'insurance_company' => ['insurance_company_name' => 'Late Insurer'],
    ])->assertOk()
        ->assertJsonPath('scope_of_work', 'Dry and repair')
        ->assertJsonPath('causes_of_loss.0.value', $cause->uuid)
        ->assertJsonPath('alliances.0.alliance_company.value', $alliance->uuid)
        ->assertJsonPath('summary.insurance_company.label', 'Late Insurer');

    $this->patchJson("/api/claims/{$claim->uuid}", ['cause_of_loss_uuids' => [], 'alliances' => []])
        ->assertOk()
        ->assertJsonPath('causes_of_loss', [])
        ->assertJsonPath('alliances', []);
});

it('refuses a save over a newer version', function (): void {
    $actor = claimUser(claimPermissions(manager: false));
    Sanctum::actingAs($actor);
    $claim = Claim::factory()->create(['user_id_ref_by' => $actor->id]);

    $this->patchJson("/api/claims/{$claim->uuid}", [
        'policy_number' => 'NEW',
        'updated_at' => now()->subHour()->toIso8601String(),
    ])->assertStatus(422)->assertJsonValidationErrors(['updated_at']);
});

it('keeps a property and a claimant that have claims', function (): void {
    Sanctum::actingAs(claimUser([
        ...claimPermissions(manager: true), PermissionName::DeleteProperty, PermissionName::DeleteCustomer,
    ]));
    $this->postJson('/api/claims', claimPayload())->assertCreated();
    $claim = Claim::query()->firstOrFail();
    $property = Property::query()->findOrFail($claim->property_id);

    $claimant = Customer::query()->findOrFail($claim->customer_id);

    $this->deleteJson("/api/properties/{$property->uuid}")->assertStatus(422);
    $this->deleteJson("/api/customers/{$claimant->uuid}")->assertStatus(422);
    expect($property->fresh()?->deleted_at)->toBeNull()
        ->and($claimant->fresh()?->deleted_at)->toBeNull();

    $this->deleteJson("/api/claims/{$claim->uuid}")->assertNoContent();
    $this->deleteJson("/api/properties/{$property->uuid}")->assertNoContent();

    $this->postJson("/api/claims/{$claim->uuid}/restore")->assertStatus(422)->assertJsonValidationErrors(['uuids']);
});

it('filters by status and date of loss', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $match = Claim::factory()->create(['date_of_loss' => '2026-03-15']);
    Claim::factory()->create(['date_of_loss' => '2026-05-01']);
    $status = ClaimStatus::query()->findOrFail($match->claim_status_id);

    $this->getJson("/api/claims?claim_status={$status->uuid}")->assertOk()->assertJsonPath('total', 1);
    $this->getJson('/api/claims?date_of_loss_from=2026-03-15&date_of_loss_to=2026-03-15')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.uuid', $match->uuid);
    $this->getJson("/api/claims?search={$match->claim_internal_id}")->assertOk()->assertJsonPath('total', 1);
});

it('exports only the claims the actor reaches', function (): void {
    $actor = claimUser([...claimPermissions(manager: false), PermissionName::ExportClaim]);
    Sanctum::actingAs($actor);
    Claim::factory()->create(['user_id_ref_by' => $actor->id, 'claim_internal_id' => 'MINE-1', 'claim_number' => 'INS-77', 'policy_number' => '=2+3']);
    Claim::factory()->create(['claim_internal_id' => 'THEIRS-1']);

    $csv = $this->get('/api/claims/export/csv')->assertOk()->streamedContent();

    expect($csv)->toContain('MINE-1')->not->toContain('THEIRS-1')->toContain("'=2+3")
        // One number per claim: the office's.
        ->toContain('Claim number')->not->toContain('INS-77')->not->toContain('Internal id');
});

it('lists options without contact data for a user who cannot read customers', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $customer = Customer::factory()->create(['first_name' => 'Zed', 'last_name' => 'Quill', 'email' => 'zed@example.com']);
    InsuranceCompany::factory()->create(['insurance_company_name' => 'Acme Mutual']);

    $this->getJson('/api/claims/options/customers?search=quill')
        ->assertOk()
        ->assertExactJson([['value' => $customer->uuid, 'label' => 'Zed Quill']]);
    $this->getJson('/api/claims/options/customers?search=zed@example.com')->assertOk()->assertExactJson([]);
    $this->getJson('/api/claims/options/insurance-companies?search=acme')->assertOk()->assertJsonCount(1);
    $this->getJson('/api/claims/options/property-roles')->assertOk()->assertJsonCount(2);
});

it('keeps personal data out of the audit log', function (): void {
    // May add the new claimant to the property on file.
    Sanctum::actingAs(claimUser([...claimPermissions(manager: false), PermissionName::UpdateProperty]));
    $payload = claimPayload(['customer' => newClaimant(), 'customer_role' => 'co-owner', 'description_of_loss' => 'Secret story']);
    unset($payload['customer_uuid']);

    $this->postJson('/api/claims', $payload)->assertCreated();

    $log = Activity::query()->get()->toJson();

    expect($log)->not->toContain('maria.lopez@example.com')
        ->not->toContain('Secret story')
        ->not->toContain('POL-100')
        ->and(Activity::query()->where('log_name', 'claim')->exists())->toBeTrue();
});

it('registers a new claimant, property and both other signers in one request', function (): void {
    Sanctum::actingAs(claimUser([...claimPermissions(manager: true), PermissionName::UpdateProperty]));
    $existing = Customer::factory()->create(['first_name' => 'Ana', 'last_name' => 'Diaz']);
    $payload = claimPayload([
        'customer' => newClaimant(),
        'property' => ['address' => '12 Bayou Road'],
        'signers' => [
            ['role' => 'co-owner', 'customer' => newClaimant(['first_name' => 'juan', 'email' => 'juan@example.com'])],
            ['role' => 'additional-signer', 'customer_uuid' => $existing->uuid],
        ],
    ]);
    unset($payload['customer_uuid'], $payload['property_uuid']);

    $response = $this->postJson('/api/claims', $payload)->assertCreated();

    expect($response->json('signers.*.role'))->toBe(['owner', 'co-owner', 'additional-signer'])
        ->and($response->json('signers.*.is_claimant'))->toBe([true, false, false])
        ->and($response->json('signers.1.name'))->toBe('Juan Lopez');
});

it('will not put a new person on a property the filer neither registered nor manages', function (bool $manager): void {
    // Managing claims is not managing properties.
    Sanctum::actingAs(claimUser(claimPermissions(manager: $manager)));
    $asClaimant = claimPayload(['customer' => newClaimant(), 'customer_role' => 'co-owner']);
    unset($asClaimant['customer_uuid']);
    $asSigner = claimPayload(['signers' => [['role' => 'co-owner', 'customer' => newClaimant()]]]);
    $links = CustomerProperty::query()->count();
    $customers = Customer::query()->count();

    $this->postJson('/api/claims', $asClaimant)->assertUnprocessable()->assertJsonValidationErrors('customer');
    $this->postJson('/api/claims', $asSigner)->assertUnprocessable()->assertJsonValidationErrors('signers.0.customer');

    expect(Claim::query()->count())->toBe(0)
        ->and(CustomerProperty::query()->count())->toBe($links)
        ->and(Customer::query()->count())->toBe($customers);

    Sanctum::actingAs(claimUser([...claimPermissions(manager: false), PermissionName::UpdateProperty]));
    $this->postJson('/api/claims', $asSigner)->assertCreated();
})->with(['an inspector' => false, 'a claim manager' => true]);

it('adds the other signers to an existing property', function (): void {
    Sanctum::actingAs(claimUser([...claimPermissions(manager: true), PermissionName::UpdateProperty]));
    $payload = claimPayload([
        'signers' => [['role' => 'co-owner', 'customer' => newClaimant()]],
    ]);

    $this->postJson('/api/claims', $payload)->assertCreated()->assertJsonPath('signers.1.role', 'co-owner');
});

it('refuses a taken place and saves nothing', function (): void {
    Sanctum::actingAs(claimUser([...claimPermissions(manager: true), PermissionName::UpdateProperty]));
    [$property, $owner] = claimedHome();
    CustomerProperty::link(Customer::factory()->create()->id, $property->id, PropertyRole::CoOwner);
    $payload = claimPayload([
        'property_uuid' => $property->uuid,
        'customer_uuid' => $owner->uuid,
        'signers' => [['role' => 'co-owner', 'customer' => newClaimant()]],
    ]);
    $customers = Customer::query()->count();

    $this->postJson('/api/claims', $payload)->assertUnprocessable()->assertJsonValidationErrors('signers.0.role');

    expect(Claim::query()->count())->toBe(0)->and(Customer::query()->count())->toBe($customers);
});

it('validates the signer list', function (Closure $signers, string $error): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $payload = claimPayload();
    $payload['signers'] = $signers($payload);

    $this->postJson('/api/claims', $payload)->assertUnprocessable()->assertJsonValidationErrors($error);

    expect(Claim::query()->count())->toBe(0);
})->with([
    'the owner place' => [fn (): array => [['role' => 'owner', 'customer' => newClaimant()]], 'signers.0.role'],
    'nobody named' => [fn (): array => [['role' => 'co-owner']], 'signers.0.customer_uuid'],
    'no cell phone' => [
        fn (): array => [['role' => 'co-owner', 'customer' => newClaimant(['cell_phone' => ''])]],
        'signers.0.customer.cell_phone',
    ],
    'the claimant again' => [
        fn (array $payload): array => [['role' => 'co-owner', 'customer_uuid' => $payload['customer_uuid']]],
        'signers.0.customer_uuid',
    ],
    'the same role twice' => [
        fn (): array => [
            ['role' => 'co-owner', 'customer' => newClaimant()],
            ['role' => 'co-owner', 'customer' => newClaimant(['email' => 'other@example.com'])],
        ],
        'signers.0.role',
    ],
    'the same new e-mail twice' => [
        fn (): array => [
            ['role' => 'co-owner', 'customer' => newClaimant()],
            ['role' => 'additional-signer', 'customer' => newClaimant()],
        ],
        'signers.0.customer.email',
    ],
]);

it('does not change signers through an update', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $uuid = $this->postJson('/api/claims', claimPayload())->assertCreated()->json('summary.uuid');

    $this->patchJson('/api/claims/'.$uuid, ['signers' => [['role' => 'co-owner', 'customer' => newClaimant()]]])
        ->assertUnprocessable()->assertJsonValidationErrors('signers');
});

it('will not put an existing customer on a property without UPDATE_PROPERTY', function (Closure $payload, string $error): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $stranger = Customer::factory()->create();
    $body = $payload(claimPayload(), $stranger);
    $links = CustomerProperty::query()->count();
    $properties = Property::query()->count();

    $this->postJson('/api/claims', $body)->assertUnprocessable()->assertJsonValidationErrors($error);

    expect(Claim::query()->count())->toBe(0)
        ->and(CustomerProperty::query()->count())->toBe($links)
        ->and(Property::query()->count())->toBe($properties);
})->with([
    'as claimant of a new property' => [
        fn (array $body, Customer $stranger): array => [
            ...array_diff_key($body, ['property_uuid' => true]),
            'customer_uuid' => $stranger->uuid,
            'property' => ['address' => '1 Invented Street'],
        ],
        'customer_uuid',
    ],
    'as claimant of another property' => [
        fn (array $body, Customer $stranger): array => [...$body, 'customer_uuid' => $stranger->uuid, 'customer_role' => 'co-owner'],
        'customer_uuid',
    ],
    'as signer of an existing property' => [
        fn (array $body, Customer $stranger): array => [...$body, 'signers' => [['role' => 'co-owner', 'customer_uuid' => $stranger->uuid]]],
        'signers.0.customer_uuid',
    ],
    'as signer of a new property' => [
        fn (array $body, Customer $stranger): array => [
            ...array_diff_key($body, ['property_uuid' => true, 'customer_uuid' => true]),
            'customer' => newClaimant(),
            'property' => ['address' => '2 Invented Street'],
            'signers' => [['role' => 'co-owner', 'customer_uuid' => $stranger->uuid]],
        ],
        'signers.0.customer_uuid',
    ],
]);

it('holds the same rule when a claim is updated', function (): void {
    $actor = claimUser(claimPermissions(manager: false));
    Sanctum::actingAs($actor);
    $uuid = $this->postJson('/api/claims', claimPayload())->assertCreated()->json('summary.uuid');
    [$otherProperty, $stranger] = claimedHome();
    $links = CustomerProperty::query()->count();

    $this->patchJson('/api/claims/'.$uuid, ['customer_uuid' => $stranger->uuid])
        ->assertUnprocessable()->assertJsonValidationErrors('customer_uuid');
    $this->patchJson('/api/claims/'.$uuid, ['property_uuid' => $otherProperty->uuid, 'customer_role' => 'co-owner'])
        ->assertUnprocessable()->assertJsonValidationErrors('customer_uuid');

    expect(CustomerProperty::query()->count())->toBe($links);

    Sanctum::actingAs(claimUser([...claimPermissions(manager: true), PermissionName::UpdateProperty]));
    $this->patchJson('/api/claims/'.$uuid, ['customer_uuid' => $stranger->uuid, 'customer_role' => 'co-owner'])->assertOk();
});

it('restores claims in bulk', function (): void {
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $claims = Claim::factory()->count(2)->create();
    $claims->each->delete();

    $this->postJson('/api/claims/bulk-restore', ['uuids' => $claims->pluck('uuid')->all()])
        ->assertOk()
        ->assertJsonPath('affected', 2);
    $this->postJson('/api/claims/bulk-restore', [])->assertUnprocessable()->assertJsonValidationErrors('uuids');

    expect(Claim::query()->count())->toBe(2);
});

it('does not let someone restore a claim that is not theirs', function (): void {
    Sanctum::actingAs(claimUser([
        ...claimPermissions(manager: false), PermissionName::RestoreClaim, PermissionName::BulkRestoreClaim,
    ]));
    $theirs = Claim::factory()->create();
    $theirs->delete();

    $this->postJson("/api/claims/{$theirs->uuid}/restore")->assertForbidden();
    $this->postJson('/api/claims/bulk-restore', ['uuids' => [$theirs->uuid]])->assertOk()->assertJsonPath('affected', 0);

    expect(Claim::query()->count())->toBe(0);
});

it('exports xlsx and pdf files', function (string $format, string $signature): void {
    Sanctum::actingAs(claimUser([...claimPermissions(manager: true), PermissionName::ExportClaim]));
    Claim::factory()->create();

    $response = $this->get('/api/claims/export/'.$format)->assertOk();
    $body = $format === 'pdf' ? $response->getContent() : $response->streamedContent();

    expect($body)->toStartWith($signature);
})->with([['xlsx', 'PK'], ['pdf', '%PDF']]);

it('refuses a pdf export over the row limit', function (): void {
    $actor = claimUser([...claimPermissions(manager: true), PermissionName::ExportClaim]);
    Sanctum::actingAs($actor);
    $shared = Claim::factory()->create();
    Claim::factory()->count(ExportLimit::PDF_CHUNKED)->create([
        ...$shared->only(['property_id', 'type_damage_id', 'claim_status_id']),
        'user_id_ref_by' => $actor->id,
    ]);

    $this->getJson('/api/claims/export/pdf')->assertStatus(422);
});
