<?php

declare(strict_types=1);

use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\Sanctum;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Models\Invoice;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

require_once __DIR__.'/Support/invoices.php';

dataset('invoice screens', [
    ['GET', ''], ['GET', '/create'], ['POST', ''], ['GET', '/{id}'], ['GET', '/{id}/edit'], ['PUT', '/{id}'],
    ['DELETE', '/{id}'], ['PATCH', '/{id}/restore'], ['GET', '/{id}/pdf'], ['GET', '/export/csv'],
    ['GET', '/options/claims'], ['POST', '/bulk-delete'], ['POST', '/bulk-restore'],
    ['POST', '/{id}/send'], ['POST', '/{id}/reopen'], ['POST', '/{id}/pay'], ['POST', '/{id}/cancel'],
]);

it('sends a guest to sign in from every route', function (string $method, string $path): void {
    $this->call($method, '/invoices'.str_replace('{id}', (string) Str::uuid7(), $path))->assertRedirect('/login');
})->with('invoice screens');

it('refuses a user without the permission with 403', function (string $method, string $path): void {
    $this->actingAs(estimator([]))
        ->call($method, '/invoices'.str_replace('{id}', (string) Str::uuid7(), $path))
        ->assertForbidden();
})->with('invoice screens');

it('creates, shows, sends and locks through the screens', function (): void {
    [$actor, $claim, $estimate] = invoiceReadyClaim();
    $this->actingAs($actor, 'web');

    $this->get("/invoices/create?claim={$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Invoices/Create')
        ->where('claim.value', $claim->uuid)
        ->where('claimNotReady', false)
        ->where('source.estimate_uuid', $estimate)
        ->where('source.bill_to_name', 'Rosa Delgado')
        ->has('source.items', 2));
    $this->getJson('/invoices/options/claims')->assertOk()->assertJsonPath('0.value', $claim->uuid);

    // The body the form sends: blanks as empty strings.
    $this->post('/invoices', [
        'claim_uuid' => $claim->uuid,
        'estimate_uuid' => $estimate,
        'invoice_date' => '2026-12-21',
        'bill_to_name' => 'Rosa Delgado',
        'bill_to_address' => '1 Main St',
        'bill_to_phone' => '',
        'bill_to_email' => '',
        'date_received' => '',
        'notes' => '',
        'amount_paid' => '0',
        'items' => [['service_date' => '', 'service_name' => 'Drywall', 'description' => '', 'unit' => 'SF', 'quantity' => '1', 'rate' => '5', 'taxable' => false]],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $invoice = Invoice::query()->sole();

    $this->get("/invoices/{$invoice->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Invoices/Show')
        ->where('canUpdate', true)
        ->where('canSend', true)
        ->where('canPay', false)
        ->where('canCancel', true));
    $this->get('/invoices')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Invoices/Index')
        ->where('invoices.total', 1));

    $this->from("/invoices/{$invoice->uuid}")
        ->post("/invoices/{$invoice->uuid}/send")
        ->assertRedirect("/invoices/{$invoice->uuid}");
    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Sent);

    // Only a draft has an edit screen.
    $this->get("/invoices/{$invoice->uuid}/edit")->assertRedirect("/invoices/{$invoice->uuid}");
});

it('lands a form submitted twice on the one invoice it made', function (): void {
    [$actor, $claim, $estimate] = invoiceReadyClaim();
    $this->actingAs($actor, 'web');
    $body = ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate, 'idempotency_key' => (string) Str::uuid7()];

    $this->post('/invoices', $body)->assertSessionHasNoErrors()->assertRedirect();
    $this->post('/invoices', $body)->assertSessionHasNoErrors()->assertRedirect('/invoices/'.Invoice::query()->sole()->uuid);

    expect(Invoice::query()->count())->toBe(1);
});

it('offers no delete for an invoice that holds a payment', function (): void {
    [$actor, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate, ['amount_paid' => '100']);
    $this->actingAs($actor, 'web');

    $this->get("/invoices/{$uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canUpdate', true)
        ->where('canDelete', false));
    $this->delete("/invoices/{$uuid}")->assertSessionHasErrors('status');
    expect(Invoice::query()->count())->toBe(1);
});

it('offers nothing to fill for a claim without an approved estimate', function (): void {
    $actor = biller();
    $claim = estimateClaim($actor);
    filedEstimate($actor, $claim);
    $this->actingAs($actor, 'web');

    $this->get("/invoices/create?claim={$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('claim', null)
        ->where('claimNotReady', true)
        ->where('source', null));
    $this->getJson('/invoices/options/claims')->assertOk()->assertExactJson([]);
});

it('offers the invoice on the claim only once an estimate is approved', function (): void {
    $actor = biller();
    $claim = estimateClaim($actor);
    $viewer = PermissionName::ViewClaim;
    Permission::query()->firstOrCreate(['name' => $viewer->value, 'guard_name' => 'web']);
    $actor->givePermissionTo($viewer->value);
    filedEstimate($actor, $claim);
    $this->actingAs($actor, 'web');

    $this->get("/claims/{$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('canCreateInvoice', true)
        ->where('invoiceReady', false)
        ->where('invoiceCount', 0));

    $estimate = approvedEstimate($actor, $claim);
    $this->actingAs($actor, 'web');

    $this->get("/claims/{$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('invoiceReady', true)
        ->where('invoiceIssued', false));

    Sanctum::actingAs($actor);
    filedInvoice($claim, $estimate);
    $this->actingAs($actor, 'web');

    $this->get("/claims/{$claim->uuid}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('invoiceCount', 1)
        ->where('latestInvoiceUuid', Invoice::query()->sole()->uuid));
});
