<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Queries\EstimateClaimOptionsQuery;
use Modules\Products\Models\Product;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Ports\ScopeSheetDirectory;

uses(RefreshDatabase::class);

require_once __DIR__.'/Support/estimates.php';

it('sends a guest to sign in from every route', function (string $method, string $path): void {
    $this->call($method, '/estimates'.str_replace('{id}', (string) Str::uuid7(), $path))->assertRedirect('/login');
})->with([
    ['GET', ''], ['GET', '/create'], ['POST', ''], ['GET', '/{id}'], ['GET', '/{id}/edit'], ['PUT', '/{id}'],
    ['DELETE', '/{id}'], ['PATCH', '/{id}/restore'], ['GET', '/{id}/pdf'], ['GET', '/export/csv'],
    ['GET', '/options/claims'], ['GET', '/options/products'], ['POST', '/bulk-delete'], ['POST', '/bulk-restore'],
    ['POST', '/{id}/send'], ['POST', '/{id}/reopen'], ['POST', '/{id}/approve'], ['POST', '/{id}/reject'],
]);

it('refuses a user without the permission with 403', function (string $method, string $path): void {
    $this->actingAs(estimator([]))
        ->call($method, '/estimates'.str_replace('{id}', (string) Str::uuid7(), $path))
        ->assertForbidden();
})->with([
    ['GET', ''], ['GET', '/create'], ['POST', ''], ['GET', '/{id}'], ['GET', '/{id}/edit'], ['PUT', '/{id}'],
    ['DELETE', '/{id}'], ['PATCH', '/{id}/restore'], ['GET', '/{id}/pdf'], ['GET', '/export/csv'],
    ['GET', '/options/claims'], ['GET', '/options/products'], ['POST', '/bulk-delete'], ['POST', '/bulk-restore'],
    ['POST', '/{id}/send'], ['POST', '/{id}/reopen'], ['POST', '/{id}/approve'], ['POST', '/{id}/reject'],
]);

it('creates, shows, sends and edits through the screens', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    $this->actingAs($actor);

    $this->get("/estimates/create?claim={$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Estimates/Create')
        ->where('claim.value', $claim->uuid)
        ->where('claimNotReady', false)
        ->where('parent', null));

    // The body the form sends: amounts as strings, blanks as zero.
    $this->post('/estimates', [...draftPayload($claim), 'parent_uuid' => null, 'notes' => ''])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
    $estimate = Estimate::query()->sole();

    $this->get("/estimates/{$estimate->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Estimates/Show')
        ->where('estimate.total', '187.00')
        ->where('canUpdate', true)
        ->where('canSend', true)
        ->where('canDecide', false)
        ->where('canViewClaim', false)
        ->where('canSupplement', false));

    $this->get('/estimates')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Estimates/Index')
        ->where('estimates.total', 1));

    $this->from("/estimates/{$estimate->uuid}")
        ->post("/estimates/{$estimate->uuid}/send")
        ->assertRedirect("/estimates/{$estimate->uuid}");
    expect($estimate->refresh()->status)->toBe(EstimateStatus::Sent);

    // Only a draft has an edit screen.
    $this->get("/estimates/{$estimate->uuid}/edit")->assertRedirect("/estimates/{$estimate->uuid}");
});

it('returns field errors to the form, and the gate to the claim field', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor, registered: false);
    $this->actingAs($actor);

    $this->from('/estimates/create')
        ->post('/estimates', draftPayload($claim))
        ->assertSessionHasErrors('claim_uuid');
    $this->from('/estimates/create')
        ->post('/estimates', draftPayload($claim, ['items' => [['name' => '', 'unit' => 'EA', 'quantity' => '1', 'unit_price' => '1']]]))
        ->assertSessionHasErrors('items.0.name');
    $this->get("/estimates/create?claim={$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('claim', null)
        ->where('claimNotReady', true));
});

it('offers only reachable claims with a registered scope sheet', function (): void {
    $actor = estimator();
    $ready = estimateClaim($actor, 'CLM-100');
    estimateClaim($actor, 'CLM-200', registered: false);
    estimateClaim(estimator(), 'CLM-300');

    $this->actingAs($actor)
        ->getJson('/estimates/options/claims')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.value', $ready->uuid);
});

it('finds a ready claim even when newer claims are not ready', function (): void {
    $actor = estimator();
    $ready = estimateClaim($actor, 'CLM-OLD');
    foreach (['CLM-1', 'CLM-2', 'CLM-3'] as $reference) {
        estimateClaim($actor, $reference, registered: false);
    }

    // Two claims per round: the old one is only reached in the second.
    $found = (new EstimateClaimOptionsQuery(app(ScopeSheetDirectory::class), pageSize: 2))->search($actor, null);

    expect(array_map(static fn ($option) => $option->value, $found))->toBe([$ready->uuid]);
});

it('opens a parent estimate on the create screen only for someone who may read estimates', function (): void {
    $writer = estimator();
    $claim = estimateClaim($writer);
    $parent = Estimate::factory()->create([
        'claim_id' => $claim->id,
        'created_by' => $writer->id,
        'status' => EstimateStatus::Approved,
    ]);
    // Reaches every claim, so the refusal can only be about the missing right to read.
    $createOnly = estimator([PermissionName::CreateEstimate, PermissionName::ManageAllClaim]);

    $this->actingAs($createOnly)->get("/estimates/create?parent={$parent->uuid}")->assertForbidden();
    $this->actingAs($writer)->get("/estimates/create?parent={$parent->uuid}")->assertOk();
});

it('searches the price list for a line', function (): void {
    Product::factory()->create(['product_name' => 'Air mover', 'price' => '30.00', 'unit' => 'EA']);
    Product::factory()->create(['product_name' => 'Dehumidifier']);

    $this->actingAs(estimator())
        ->getJson('/estimates/options/products?search=air')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.name', 'Air mover')
        ->assertJsonPath('0.price', '30.00');
});

it('tells the claim screen what it may do about estimates', function (): void {
    $actor = estimator([...writerPermissions(), PermissionName::ViewClaim]);
    $claim = estimateClaim($actor, registered: false);
    $this->actingAs($actor);

    $this->get("/claims/{$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('estimateCount', 0)
        ->where('canCreateEstimate', true)
        ->where('estimateReady', false));

    registeredScopeSheet($claim, $actor);
    $this->post('/estimates', draftPayload($claim))->assertSessionHasNoErrors();
    $uuid = Estimate::query()->sole()->uuid;

    $this->get("/claims/{$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('estimateReady', true)
        ->where('estimateCount', 1)
        ->where('latestEstimateUuid', $uuid)
        ->where('estimateApproved', false));
});

it('offers approve and reject to someone other than the author', function (): void {
    // Owns the claim, so they reach its estimates without any claim-wide right.
    $reviewer = estimator([PermissionName::ViewEstimate, PermissionName::ApproveEstimate]);
    $claim = estimateClaim($reviewer);
    $estimate = Estimate::factory()->create([
        'claim_id' => $claim->id,
        'created_by' => estimator([])->id,
        'status' => EstimateStatus::Sent,
    ]);

    $this->actingAs($reviewer)->get("/estimates/{$estimate->uuid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canDecide', true));

    // The author holds the same right, but the server refuses their own decision: no dead button.
    $estimate->forceFill(['created_by' => $reviewer->id])->save();

    $this->get("/estimates/{$estimate->uuid}")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('canDecide', false));
});
