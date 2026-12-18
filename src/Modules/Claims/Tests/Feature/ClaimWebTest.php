<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Modules\Claims\Models\Claim;
use Modules\Claims\Models\ClaimAgreement;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Enums\Role as RoleName;

require_once __DIR__.'/../Support/claim-helpers.php';

uses(RefreshDatabase::class);

function claimWebUser(PermissionName ...$permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

it('redirects guests to login', function (): void {
    $this->get('/claims')->assertRedirect('/login');
    $this->get('/claims/options/customers')->assertRedirect('/login');
});

it('refuses a user without the permission with 403', function (): void {
    $this->actingAs(claimWebUser())->get('/claims')->assertForbidden();
});

it('lists, shows and soft deletes a claim of the signed-in user', function (): void {
    $actor = claimWebUser(PermissionName::ViewAnyClaim, PermissionName::ViewClaim, PermissionName::DeleteClaim);
    $claim = Claim::factory()->create(['user_id_ref_by' => $actor->id]);

    // The pages arrive with the frontend; the props are the contract they read.
    $this->actingAs($actor)->get('/claims')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Claims/Index', false)->where('claims.total', 1));

    $this->actingAs($actor)->get("/claims/{$claim->uuid}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Claims/Show', false)->where('claim.summary.uuid', $claim->uuid));

    $this->actingAs($actor)->from('/claims')->delete("/claims/{$claim->uuid}")->assertRedirect('/claims');

    expect($claim->fresh()?->deleted_at)->not->toBeNull();
});

it('answers 422 to an invalid claim', function (): void {
    $this->actingAs(claimWebUser(PermissionName::CreateClaim))
        ->postJson('/claims', [])
        ->assertStatus(422);
});

it('files and edits a claim through the web', function (): void {
    Queue::fake();
    $actor = claimUser(claimPermissions(manager: false));
    $this->actingAs($actor)->get('/claims/create')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Claims/Create', false)->where('canAssign', false));

    $response = $this->actingAs($actor)->post('/claims', claimPayload());
    $claim = Claim::query()->sole();
    $response->assertRedirect(route('claims.show', ['uuid' => $claim->uuid]));

    $this->actingAs($actor)->get("/claims/{$claim->uuid}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Claims/Edit', false)->where('claim.summary.uuid', $claim->uuid));
    $this->actingAs($actor)->put("/claims/{$claim->uuid}", ['scope_of_work' => 'Dry and repair'])
        ->assertRedirect(route('claims.show', ['uuid' => $claim->uuid]));

    expect($claim->fresh()?->scope_of_work)->toBe('Dry and repair');
});

it('deletes and restores claims through the web', function (): void {
    $actor = claimUser(claimPermissions(manager: true));
    $claims = Claim::factory()->count(2)->create();
    $uuids = ['uuids' => $claims->pluck('uuid')->all()];

    $this->actingAs($actor)->from('/claims')->post('/claims/bulk-delete', $uuids)->assertRedirect('/claims');
    expect(Claim::query()->count())->toBe(0);
    $this->actingAs($actor)->from('/claims')->post('/claims/bulk-restore', $uuids)->assertRedirect('/claims');
    expect(Claim::query()->count())->toBe(2);

    $claims->firstOrFail()->delete();
    $this->actingAs($actor)->from('/claims')->patch('/claims/'.$claims->firstOrFail()->uuid.'/restore')->assertRedirect('/claims');

    expect(Claim::query()->count())->toBe(2);
});

it('exports, links a document, assigns an adjuster and asks for an agreement through the web', function (): void {
    Queue::fake();
    Storage::fake('r2_private');
    config(['filesystems.disks.r2_private.bucket' => 'private-test']);
    Storage::disk('r2_private')->buildTemporaryUrlsUsing(fn (string $path): string => 'https://files.test/'.$path);
    $actor = claimUser([...claimPermissions(manager: true), PermissionName::ExportClaim]);
    $adjuster = userInRole(RoleName::PublicAdjuster);
    $claim = Claim::factory()->create(['claim_internal_id' => 'WEB-1']);
    $url = '/claims/'.$claim->uuid;

    expect($this->actingAs($actor)->get('/claims/export/csv')->assertOk()->streamedContent())->toContain('WEB-1');

    $this->actingAs($actor)->put($url.'/public-adjuster', ['public_adjuster_uuid' => $adjuster->uuid])
        ->assertRedirect(route('claims.show', ['uuid' => $claim->uuid]));
    $this->actingAs($actor)->getJson($url.'/public-adjuster/document')->assertNotFound();
    $this->actingAs($actor)->postJson($url.'/agreement')->assertStatus(422)->assertJsonValidationErrors('agreement');

    $agreement = new ClaimAgreement;
    $agreement->claim_id = $claim->id;
    $agreement->user_id = $actor->id;
    $agreement->full_pdf_path = 'claim-documents/'.$claim->uuid.'/agreement.pdf';
    $agreement->save();

    $this->actingAs($actor)->getJson($url.'/agreement/document')
        ->assertOk()
        ->assertJsonPath('url', 'https://files.test/'.$agreement->full_pdf_path);
});

it('accepts the request the create wizard sends, blanks included', function (): void {
    Queue::fake();
    $actor = claimUser(claimPermissions(manager: false));
    // The shape of `toCreatePayload` in resources/js/Modules/Claims/schemas/claim.ts.
    $person = fn (string $first, string $email): array => [
        'first_name' => $first, 'last_name' => 'Lopez', 'email' => $email, 'cell_phone' => '(713) 555-0142',
    ];
    $payload = [
        ...claimPayload(),
        'claim_internal_id' => '',
        'claim_number' => '',
        'date_of_loss' => null,
        'claim_date' => null,
        'work_date' => null,
        'number_of_floors' => null,
        'description_of_loss' => '',
        'damage_description' => '',
        'scope_of_work' => '',
        'customer_reviewed' => false,
        'cause_of_loss_uuids' => [],
        'alliances' => [],
        'customer' => $person('Maria', 'maria@example.com'),
        'property' => [
            'address' => '10 Main St', 'address_2' => '', 'city' => '', 'state' => '',
            'zip_code' => '', 'country' => 'US', 'latitude' => '', 'longitude' => '',
        ],
        'signers' => [['role' => 'co-owner', 'customer' => $person('Carlos', 'carlos@example.com')]],
        'insurance_company' => ['insurance_company_name' => 'Acme Mutual', 'phone' => '', 'email' => '', 'website' => '', 'address' => ''],
        'public_company' => ['public_company_name' => 'Claim Helpers', 'phone' => '', 'email' => '', 'website' => '', 'address' => ''],
        'mortgage_company' => ['mortgage_company_name' => 'Loan Co', 'phone' => '', 'email' => '', 'website' => '', 'address' => ''],
    ];
    unset($payload['customer_uuid'], $payload['property_uuid']);

    $this->actingAs($actor)->post('/claims', $payload)->assertSessionHasNoErrors()->assertRedirect();

    $claim = Claim::query()->sole();

    expect($claim->claim_internal_id)->toStartWith('AQ-')
        ->and($claim->contacts())->toHaveCount(2)
        ->and($claim->insurance_company_id)->not->toBeNull();
});

it('sends the list filters with the page, so viewing is enough', function (): void {
    ClaimStatus::factory()->create(['claim_status_name' => 'Aaa open']);
    TypeDamage::factory()->create(['type_damage_name' => 'Aaa water']);
    InsuranceCompany::factory()->create(['insurance_company_name' => 'Aaa mutual']);

    $this->actingAs(claimWebUser(PermissionName::ViewAnyClaim))->get('/claims')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Claims/Index', false)
            ->where('statusOptions.0.label', 'Aaa open')
            ->where('damageTypeOptions.0.label', 'Aaa water')
            ->where('insuranceCompanyOptions.0.label', 'Aaa mutual'));
});

it('names the fields of a refused claim in words', function (): void {
    $errors = $this->actingAs(claimWebUser(PermissionName::CreateClaim))
        ->postJson('/claims', [
            'customer' => ['first_name' => 'Maria'],
            'signers' => [['role' => 'co-owner', 'customer' => ['first_name' => 'Ana']]],
        ])
        ->assertStatus(422)
        ->json('errors');

    expect($errors['customer.email'][0])->toContain('customer email')->not->toContain('customer.email')
        ->and($errors['signers.0.customer.email'][0])->toContain('signer customer email')
        ->and($errors['claim_status_uuid'][0])->toContain('status')->not->toContain('uuid');
});
