<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Estimates\Models\Estimate;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Models\Invoice;
use Shared\Domain\Ports\ExportPort;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

require_once __DIR__.'/Support/invoices.php';

dataset('invoice routes', [
    ['GET', ''], ['POST', ''], ['GET', '/{id}'], ['PUT', '/{id}'], ['DELETE', '/{id}'], ['POST', '/{id}/restore'],
    ['GET', '/{id}/pdf'], ['GET', '/export/csv'], ['POST', '/bulk-delete'], ['POST', '/bulk-restore'],
    ['POST', '/{id}/send'], ['POST', '/{id}/reopen'], ['POST', '/{id}/pay'], ['POST', '/{id}/cancel'],
]);

it('answers 401 to a guest on every route', function (string $method, string $path): void {
    $this->json($method, '/api/invoices'.str_replace('{id}', (string) Str::uuid7(), $path))->assertUnauthorized();
})->with('invoice routes');

it('refuses a user without the permission with 403', function (string $method, string $path): void {
    Sanctum::actingAs(estimator([]));

    $this->json($method, '/api/invoices'.str_replace('{id}', (string) Str::uuid7(), $path))->assertForbidden();
})->with('invoice routes');

it('refuses to invoice a claim whose estimate is not approved', function (array $moves): void {
    $actor = biller();
    $claim = estimateClaim($actor);
    $estimate = filedEstimate($actor, $claim);

    foreach ($moves as $move) {
        Sanctum::actingAs($move === 'reject' ? approver() : $actor);
        $this->postJson("/api/estimates/{$estimate}/{$move}", ['updated_at' => seenVersion($estimate)])->assertOk();
    }

    Sanctum::actingAs($actor);
    $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate])
        ->assertJsonValidationErrors(['estimate_uuid' => 'Approve an estimate of this claim before invoicing it.']);

    expect(Invoice::query()->count())->toBe(0);
})->with([
    'draft' => [[]],
    'sent' => [['send']],
    'rejected' => [['send', 'reject']],
]);

it('refuses the approved estimate of another claim', function (): void {
    [$actor, $claim] = invoiceReadyClaim('CLM-A');
    $other = estimateClaim($actor, 'CLM-B');
    $foreign = approvedEstimate($actor, $other);
    Sanctum::actingAs($actor);

    $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $foreign])
        ->assertJsonValidationErrors(['estimate_uuid' => 'Only an approved estimate of this claim can be invoiced.']);

    expect(Invoice::query()->count())->toBe(0);
});

it('refuses another person\'s claim with 403', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    Sanctum::actingAs(biller());

    $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate])->assertForbidden();
});

it('bills the approved estimate to the claim\'s customer', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();

    $response = $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate])->assertCreated();

    $invoice = Invoice::query()->sole();
    // The estimate's replacement cost, to the cent; the deductible is not taken off.
    $response->assertJsonPath('summary.total', '187.00')
        ->assertJsonPath('summary.balance_due', '187.00')
        ->assertJsonPath('summary.number', 'INV-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT))
        ->assertJsonPath('summary.estimate_number', 'CLM-100-E1')
        ->assertJsonPath('summary.bill_to_name', 'Rosa Delgado')
        ->assertJsonPath('policy_number', $claim->policy_number)
        ->assertJsonPath('items.0.service_name', 'Drywall')
        ->assertJsonPath('items.1.amount', '50.00');
});

it('names the claim by the office\'s number, not the insurer\'s', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $claim->update(['claim_number' => 'INS-77']);

    $uuid = filedInvoice($claim, $estimate);

    $this->getJson("/api/invoices/{$uuid}")->assertOk()->assertJsonPath('claim_number', 'CLM-100');
    // The insurer's stays on record; nothing shows it.
    expect(Invoice::query()->sole()->claim_number)->toBe('INS-77');

    $this->mock(ExportPort::class)->shouldReceive('pdf')->once()
        ->withArgs(fn (string $filename, string $view, array $data): bool => $data['invoice']->claimNumber === 'CLM-100')
        ->andReturn(response('%PDF'));

    $this->get("/api/invoices/{$uuid}/pdf")->assertOk();
});

it('copies the lines of the chosen estimate when the claim has several approved', function (): void {
    [$actor, $claim] = invoiceReadyClaim();
    $second = approvedEstimate($actor, $claim);
    Sanctum::actingAs($actor);

    $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $second])
        ->assertCreated()
        ->assertJsonPath('summary.estimate_number', 'CLM-100-E2')
        ->assertJsonPath('items.0.service_name', 'Drywall');
});

it('keeps a draft saveable when the customer has a long e-mail and the property a long address', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $email = str_repeat('a', 64).'@'.str_repeat('b', 60).'.example.com';
    $address = str_repeat('x', 700);
    $claim->customer?->forceFill(['email' => $email])->save();
    $uuid = filedInvoice($claim, $estimate);

    $this->getJson("/api/invoices/{$uuid}")->assertJsonPath('bill_to_email', $email);
    $this->putJson("/api/invoices/{$uuid}", ['items' => [], 'bill_to_email' => $email, 'bill_to_address' => $address])->assertOk();
});

it('keeps an invoice that holds a payment', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $paid = filedInvoice($claim, $estimate, ['amount_paid' => '100']);

    $this->deleteJson("/api/invoices/{$paid}")->assertJsonValidationErrors('status');
    $this->postJson('/api/invoices/bulk-delete', ['uuids' => [$paid]])->assertOk()->assertJsonPath('affected', 0);

    // Cancelling keeps what was paid on record, so it stays out of the delete as well.
    $this->postJson("/api/invoices/{$paid}/send")->assertOk();
    $this->postJson("/api/invoices/{$paid}/cancel", ['updated_at' => seenInvoice($paid)])->assertOk();
    $this->deleteJson("/api/invoices/{$paid}")->assertJsonValidationErrors('status');

    // A draft whose payment was taken back is deletable again.
    $draft = filedInvoice($claim, $estimate, ['amount_paid' => '100']);
    $this->putJson("/api/invoices/{$draft}", ['items' => [['service_name' => 'Roof', 'unit' => 'EA', 'quantity' => 1, 'rate' => 187]], 'amount_paid' => '0'])->assertOk();
    $this->deleteJson("/api/invoices/{$draft}")->assertNoContent();

    expect(Invoice::query()->count())->toBe(1);
});

it('keeps what was sent, line by line, each time it is sent', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate);
    $this->postJson("/api/invoices/{$uuid}/send")->assertOk();
    $this->postJson("/api/invoices/{$uuid}/reopen")->assertOk();
    $this->putJson("/api/invoices/{$uuid}", [
        'items' => [['service_name' => 'Roof', 'description' => 'Gate code 4411', 'unit' => 'EA', 'quantity' => 1, 'rate' => '500']],
        'overhead_percent' => 0, 'profit_percent' => 0, 'tax_percent' => 0,
    ])->assertOk();
    $this->postJson("/api/invoices/{$uuid}/send")->assertOk();

    $sent = Activity::query()->where('event', 'invoice.sent')->orderBy('id')->get();

    expect($sent)->toHaveCount(2)
        ->and($sent[0]->properties['lines'])->toHaveCount(2)
        ->and($sent[0]->properties['lines'][0])->toMatchArray(['service_name' => 'Drywall', 'unit' => 'SF', 'quantity' => '100.00', 'rate_minor' => 100, 'amount_minor' => 10000])
        ->and($sent[0]->properties['total_minor'])->toBe(18700)
        ->and($sent[1]->properties['lines'])->toHaveCount(1)
        ->and($sent[1]->properties['total_minor'])->toBe(50000)
        // Free text stays out, as it does from the model log.
        ->and((string) json_encode($sent->map(static fn (Activity $activity) => $activity->properties)))->not->toContain('4411')->not->toContain('Remove and replace');
});

it('saves what was done on a draft, and keeps the amount paid within the total', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate);
    $items = [
        ['service_name' => 'Roof', 'unit' => 'EA', 'quantity' => 1, 'rate' => '10850.48', 'service_date' => '2026-12-01'],
        ['service_name' => 'Plywood', 'description' => 'Billed later if approved', 'unit' => 'EA', 'quantity' => 0, 'rate' => 80],
    ];
    $payload = ['items' => $items, 'overhead_percent' => 0, 'profit_percent' => 0, 'tax_percent' => 0];

    $this->putJson("/api/invoices/{$uuid}", [...$payload, 'amount_paid' => '10850.49'])->assertJsonValidationErrors('amount_paid');
    $this->putJson("/api/invoices/{$uuid}", [...$payload, 'amount_paid' => '3673.85', 'updated_at' => seenInvoice($uuid)])
        ->assertOk()
        ->assertJsonPath('summary.total', '10850.48')
        ->assertJsonPath('summary.balance_due', '7176.63')
        ->assertJsonPath('items.0.service_date', '2026-12-01')
        ->assertJsonPath('items.1.amount', '0.00');
    $this->putJson("/api/invoices/{$uuid}", [...$payload, 'updated_at' => '2020-01-01T00:00:00+00:00'])
        ->assertJsonValidationErrors('updated_at');
});

it('moves from draft to sent to paid, and freezes what is paid', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate);

    $this->postJson("/api/invoices/{$uuid}/pay", ['updated_at' => seenInvoice($uuid)])->assertJsonValidationErrors('status');
    $this->postJson("/api/invoices/{$uuid}/send")->assertOk()->assertJsonPath('summary.status', 'sent');
    $this->putJson("/api/invoices/{$uuid}", ['items' => []])->assertJsonValidationErrors('status');
    $this->deleteJson("/api/invoices/{$uuid}")->assertJsonValidationErrors('status');
    $this->postJson("/api/invoices/{$uuid}/pay")->assertJsonValidationErrors('updated_at');

    $this->postJson("/api/invoices/{$uuid}/pay", ['updated_at' => seenInvoice($uuid)])
        ->assertOk()
        ->assertJsonPath('summary.amount_paid', '187.00')
        ->assertJsonPath('summary.balance_due', '0.00');

    $this->postJson("/api/invoices/{$uuid}/cancel", ['updated_at' => seenInvoice($uuid)])->assertJsonValidationErrors('status');
    expect(Invoice::query()->sole()->status)->toBe(InvoiceStatus::Paid);
});

it('will not send an invoice without lines', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate, ['items' => []]);

    $this->postJson("/api/invoices/{$uuid}/send")->assertJsonValidationErrors('status');
});

it('cancels, deletes and restores', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate);

    $this->postJson("/api/invoices/{$uuid}/cancel", ['updated_at' => seenInvoice($uuid)])
        ->assertOk()
        ->assertJsonPath('summary.balance_due', '0.00');
    $this->deleteJson("/api/invoices/{$uuid}")->assertNoContent();
    $this->getJson('/api/invoices')->assertOk()->assertJsonPath('total', 0);
    $this->postJson('/api/invoices/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/invoices/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson("/api/invoices/{$uuid}/restore")->assertOk()->assertJsonPath('summary.deleted_at', null);
});

it('filters the list by status, invoice date and search, and exports the same rows', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    filedInvoice($claim, $estimate, ['invoice_date' => '2026-11-01']);
    $december = filedInvoice($claim, $estimate, ['invoice_date' => '2026-12-15', 'bill_to_name' => '=Mariela']);
    $number = (string) Invoice::query()->where('uuid', $december)->value('invoice_number');

    $this->getJson('/api/invoices?date_from=2026-12-01&date_to=2026-12-31')
        ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.uuid', $december);
    $this->getJson('/api/invoices?search='.$number)->assertJsonPath('total', 1);
    $this->getJson('/api/invoices?search=delgado')->assertJsonPath('total', 2);
    $this->getJson('/api/invoices?status=sent')->assertJsonPath('total', 0);
    $this->getJson('/api/invoices?sort=status')->assertJsonValidationErrors('sort');

    $csv = $this->get('/api/invoices/export/csv?date_from=2026-12-01')->assertOk()->streamedContent();
    // A name that a spreadsheet would run as a formula is neutralised.
    expect($csv)->toContain("'=Mariela")->not->toContain('2026-11-01');

    $this->get("/api/invoices/{$december}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get('/api/invoices/export/pdf')->assertOk();
});

it('keeps another person\'s invoices out of the list and out of reach', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate);
    Sanctum::actingAs(biller());

    $this->getJson('/api/invoices')->assertOk()->assertJsonPath('total', 0);
    $this->getJson("/api/invoices/{$uuid}")->assertForbidden();
    $this->get("/api/invoices/{$uuid}/pdf")->assertForbidden();
    $this->postJson("/api/invoices/{$uuid}/send")->assertForbidden();
});

it('keeps another person\'s invoice safe from every write', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate);
    $deleted = filedInvoice($claim, $estimate);
    $this->deleteJson("/api/invoices/{$deleted}")->assertNoContent();
    Sanctum::actingAs(biller());

    $this->putJson("/api/invoices/{$uuid}", ['items' => []])->assertForbidden();
    $this->deleteJson("/api/invoices/{$uuid}")->assertForbidden();
    $this->postJson("/api/invoices/{$deleted}/restore")->assertForbidden();

    foreach (['reopen', 'pay', 'cancel'] as $move) {
        $this->postJson("/api/invoices/{$uuid}/{$move}", ['updated_at' => '2020-01-01T00:00:00+00:00'])->assertForbidden();
    }

    // Out of reach is skipped, not refused, as for the claims.
    $this->postJson('/api/invoices/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 0);
    $this->postJson('/api/invoices/bulk-restore', ['uuids' => [$deleted]])->assertOk()->assertJsonPath('affected', 0);
    expect($this->get('/api/invoices/export/csv')->streamedContent())->not->toContain('INV-');

    expect(Invoice::query()->whereKey(Invoice::query()->where('uuid', $uuid)->value('id'))->sole()->status)->toBe(InvoiceStatus::Draft)
        ->and(Invoice::onlyTrashed()->where('uuid', $deleted)->exists())->toBeTrue();
});

it('reopens a sent invoice as a draft, and refuses a final move on a stale version', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate);

    $this->postJson("/api/invoices/{$uuid}/send")->assertOk()->assertJsonPath('sent_at', fn (?string $at): bool => $at !== null);
    $this->postJson("/api/invoices/{$uuid}/reopen")->assertOk()->assertJsonPath('summary.status', 'draft')->assertJsonPath('sent_at', null);
    $this->postJson("/api/invoices/{$uuid}/send")->assertOk();

    foreach (['pay', 'cancel'] as $move) {
        $this->postJson("/api/invoices/{$uuid}/{$move}", ['updated_at' => '2020-01-01T00:00:00+00:00'])->assertJsonValidationErrors('updated_at');
    }

    expect(Invoice::query()->sole()->status)->toBe(InvoiceStatus::Sent);
});

it('deletes only what may go in a bulk delete', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $draft = filedInvoice($claim, $estimate);
    $sent = filedInvoice($claim, $estimate);
    $this->postJson("/api/invoices/{$sent}/send")->assertOk();

    $this->postJson('/api/invoices/bulk-delete', ['uuids' => [$draft, $sent]])->assertOk()->assertJsonPath('affected', 1);

    expect(Invoice::query()->pluck('uuid')->all())->toBe([$sent]);
});

it('hides the invoices of a deleted claim until the claim is restored', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $uuid = filedInvoice($claim, $estimate);

    $claim->delete();

    $this->getJson('/api/invoices')->assertOk()->assertJsonPath('total', 0);
    $this->getJson("/api/invoices/{$uuid}")->assertNotFound();
    $this->get("/api/invoices/{$uuid}/pdf")->assertNotFound();
    $this->putJson("/api/invoices/{$uuid}", ['items' => []])->assertNotFound();
    $this->postJson("/api/invoices/{$uuid}/send")->assertNotFound();

    $claim->restore();

    $this->getJson('/api/invoices')->assertOk()->assertJsonPath('total', 1);
});

it('creates one invoice however often the same request is sent', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    $key = (string) Str::uuid7();

    $first = $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate, 'idempotency_key' => $key])->assertCreated();
    $again = $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate, 'idempotency_key' => $key, 'notes' => 'Changed'])->assertCreated();

    expect($again->json('summary.uuid'))->toBe($first->json('summary.uuid'))
        ->and($again->json('notes'))->toBeNull()
        ->and(Invoice::query()->count())->toBe(1);

    // Without a key, or with another, each request is its own invoice.
    $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate])->assertCreated();
    $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate, 'idempotency_key' => (string) Str::uuid7()])->assertCreated();
    expect(Invoice::query()->count())->toBe(3);
});

it('refuses a key that was used for another claim or estimate', function (): void {
    [$actor, $claim, $estimate] = invoiceReadyClaim('CLM-A');
    $other = estimateClaim($actor, 'CLM-B');
    $otherEstimate = approvedEstimate($actor, $other);
    Sanctum::actingAs($actor);
    $key = (string) Str::uuid7();

    $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate, 'idempotency_key' => $key])->assertCreated();
    $this->postJson('/api/invoices', ['claim_uuid' => $other->uuid, 'estimate_uuid' => $otherEstimate, 'idempotency_key' => $key])
        ->assertJsonValidationErrors('idempotency_key');
    $this->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimate, 'idempotency_key' => 'not-a-uuid'])
        ->assertJsonValidationErrors('idempotency_key');

    expect(Invoice::query()->count())->toBe(1);
});

it('records the invoice without the billed person\'s details', function (): void {
    [, $claim, $estimate] = invoiceReadyClaim();
    filedInvoice($claim, $estimate, ['notes' => 'Gate code 4411', 'bill_to_email' => 'rosa@example.com']);

    $logged = Activity::query()->where('log_name', 'invoice')->get()
        ->map(static fn (Activity $activity): string => (string) json_encode([$activity->properties, $activity->attribute_changes]))
        ->implode('');

    expect($logged)->toContain('total_minor')->not->toContain('4411')->not->toContain('rosa@example.com')->not->toContain('Delgado');
});

it('relates an invoice both ways with its claim, estimate, author and lines', function (): void {
    [$actor, $claim, $estimate] = invoiceReadyClaim();
    filedInvoice($claim, $estimate);
    $invoice = Invoice::query()->with(['claim', 'estimate', 'creator', 'items.invoice'])->sole();

    expect($invoice->claim?->is($claim))->toBeTrue()
        ->and($invoice->estimate->uuid)->toBe($estimate)
        ->and($invoice->creator->is($actor))->toBeTrue()
        ->and($invoice->items)->toHaveCount(2)
        ->and($invoice->items->first()?->invoice->is($invoice))->toBeTrue()
        ->and($claim->invoices()->sole()->is($invoice))->toBeTrue()
        ->and($invoice->estimate->invoices()->sole()->is($invoice))->toBeTrue()
        ->and($actor->createdInvoices()->sole()->is($invoice))->toBeTrue();
});
