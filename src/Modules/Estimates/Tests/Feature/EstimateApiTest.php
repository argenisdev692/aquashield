<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Claims\Models\Claim;
use Modules\Customers\Models\Customer;
use Modules\Estimates\Data\EstimateDetailData;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Modules\Products\Models\Product;
use Modules\ScopeSheets\Models\ScopeSheet;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Ports\ClaimDirectory;
use Shared\Domain\Ports\ExportPort;
use Shared\Domain\ValueObjects\ClaimHeading;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

require_once __DIR__.'/Support/estimates.php';

dataset('estimate routes', [
    ['GET', ''], ['POST', ''], ['GET', '/{id}'], ['PUT', '/{id}'], ['DELETE', '/{id}'], ['POST', '/{id}/restore'],
    ['GET', '/{id}/pdf'], ['GET', '/export/csv'], ['POST', '/bulk-delete'], ['POST', '/bulk-restore'],
    ['POST', '/{id}/send'], ['POST', '/{id}/reopen'], ['POST', '/{id}/approve'], ['POST', '/{id}/reject'],
]);

it('answers 401 to a guest on every route', function (string $method, string $path): void {
    $this->json($method, '/api/estimates'.str_replace('{id}', (string) Str::uuid7(), $path))->assertUnauthorized();
})->with('estimate routes');

it('refuses a user without the permission with 403', function (string $method, string $path): void {
    Sanctum::actingAs(estimator([]));

    $this->json($method, '/api/estimates'.str_replace('{id}', (string) Str::uuid7(), $path))->assertForbidden();
})->with('estimate routes');

it('keeps a non-owner out of restore, reopen, decisions, bulk restore and the export', function (): void {
    $owner = estimator();
    $claim = estimateClaim($owner);
    $deleted = filedEstimate($owner, $claim);
    $this->deleteJson("/api/estimates/{$deleted}")->assertNoContent();
    $sent = filedEstimate($owner, $claim);
    $this->postJson("/api/estimates/{$sent}/send")->assertOk();

    // May approve, but reaches only the claims they referred themselves.
    Sanctum::actingAs(estimator([...writerPermissions(), PermissionName::ApproveEstimate]));
    $seen = ['updated_at' => now()->toIso8601String()];

    $this->postJson("/api/estimates/{$deleted}/restore")->assertForbidden();
    $this->postJson("/api/estimates/{$sent}/reopen")->assertForbidden();
    $this->postJson("/api/estimates/{$sent}/approve", $seen)->assertForbidden();
    $this->postJson("/api/estimates/{$sent}/reject", $seen)->assertForbidden();
    $this->postJson('/api/estimates/bulk-restore', ['uuids' => [$deleted]])->assertOk()->assertJsonPath('affected', 0);

    foreach (['csv', 'xlsx', 'pdf'] as $format) {
        $this->get("/api/estimates/export/{$format}?trashed=true")->assertOk();
    }
    // The list rows are the claim's rule, so the export holds none of the owner's.
    expect($this->get('/api/estimates/export/csv')->streamedContent())->not->toContain('CLM-100')->toContain('Number');
    expect(Estimate::query()->onlyTrashed()->count())->toBe(1)
        ->and(Estimate::query()->where('uuid', $sent)->sole()->status)->toBe(EstimateStatus::Sent);
});

it('answers 422 to invalid input on update and on the bulk requests', function (): void {
    $actor = estimator();
    $uuid = filedEstimate($actor, estimateClaim($actor));
    $uuids = static fn (int $count): array => array_map(static fn (): string => (string) Str::uuid7(), range(1, $count));

    $this->putJson("/api/estimates/{$uuid}", [])->assertJsonValidationErrors('items');
    $this->putJson("/api/estimates/{$uuid}", ['items' => [['name' => 'x', 'unit' => 'EA', 'quantity' => 0, 'unit_price' => 1]]])
        ->assertJsonValidationErrors('items.0.quantity');
    $this->putJson("/api/estimates/{$uuid}", ['items' => [], 'tax_percent' => 101])->assertJsonValidationErrors('tax_percent');

    foreach (['bulk-delete', 'bulk-restore'] as $path) {
        $this->postJson("/api/estimates/{$path}", ['uuids' => []])->assertJsonValidationErrors('uuids');
        $this->postJson("/api/estimates/{$path}", ['uuids' => ['nope']])->assertJsonValidationErrors('uuids.0');
        $this->postJson("/api/estimates/{$path}", ['uuids' => $uuids(501)])->assertJsonValidationErrors('uuids');
    }
    expect(Estimate::query()->sole()->status)->toBe(EstimateStatus::Draft);
});

it('refuses descriptions too long to print together, and takes those at the cap', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    Sanctum::actingAs($actor);
    $lines = static fn (int $count, int $length): array => array_fill(0, $count, [
        'name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1, 'description' => str_repeat('é', $length),
    ]);

    $this->postJson('/api/estimates', draftPayload($claim, ['items' => $lines(300, 334)]))->assertJsonValidationErrors('items');
    expect(Estimate::query()->count())->toBe(0);

    // 300 × 333 = 99,900 characters, counted as characters and not bytes.
    $this->postJson('/api/estimates', draftPayload($claim, ['items' => $lines(300, 333)]))->assertCreated();
});

it('refuses a PDF export over its row limit, before any row is streamed', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    Estimate::factory()
        ->count(501)
        ->sequence(static fn (Sequence $row): array => ['sequence' => $row->index + 1])
        ->create(['claim_id' => $claim->id, 'created_by' => $actor->id]);
    Sanctum::actingAs($actor);

    $this->get('/api/estimates/export/pdf')->assertStatus(422);
    $this->get('/api/estimates/export/csv')->assertOk();
});

it('refuses a supplement to an estimate of another claim', function (): void {
    $writer = estimator();
    $original = approvedEstimate($writer, estimateClaim($writer, 'CLM-A'));
    $other = estimateClaim($writer, 'CLM-B');
    Sanctum::actingAs($writer);

    $this->postJson('/api/estimates', [
        'claim_uuid' => $other->uuid,
        'parent_uuid' => $original,
        'items' => [['name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1]],
    ])->assertJsonValidationErrors('parent_uuid');
    expect(Estimate::query()->count())->toBe(1);
});

it('refuses a status move on a version that has changed since it was read', function (): void {
    $actor = estimator();
    $uuid = filedEstimate($actor, estimateClaim($actor));
    $seen = seenVersion($uuid);
    $this->travel(5)->seconds();
    $this->putJson("/api/estimates/{$uuid}", ['updated_at' => $seen, 'items' => [['name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1]]])->assertOk();

    $this->postJson("/api/estimates/{$uuid}/send", ['updated_at' => $seen])->assertJsonValidationErrors('updated_at');
    expect(Estimate::query()->sole()->status)->toBe(EstimateStatus::Draft);
});

it('files a draft, computes every figure and numbers it within the claim', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor, registered: false);
    registeredScopeSheet($claim, $actor, revision: 3);
    Sanctum::actingAs($actor);

    // Subtotal 150, overhead 15, profit 15, tax 7 (the taxable 100), RCV 187.
    $this->postJson('/api/estimates', draftPayload($claim))
        ->assertCreated()
        ->assertJsonPath('summary.number', 'CLM-100-E1')
        ->assertJsonPath('summary.status', 'draft')
        ->assertJsonPath('summary.claimant', 'Rosa Delgado')
        ->assertJsonPath('subtotal', '150.00')
        ->assertJsonPath('overhead', '15.00')
        ->assertJsonPath('profit', '15.00')
        ->assertJsonPath('tax', '7.00')
        ->assertJsonPath('total', '187.00')
        ->assertJsonPath('depreciation', '10.00')
        ->assertJsonPath('actual_cash_value', '177.00')
        ->assertJsonPath('net', '152.00')
        ->assertJsonPath('scope_sheet_revision', 3)
        ->assertJsonPath('items.0.amount', '100.00')
        ->assertJsonPath('items.1.quantity', '2.00');

    $this->postJson('/api/estimates', draftPayload($claim))->assertCreated()->assertJsonPath('summary.number', 'CLM-100-E2');
});

it('estimates a claim only once its scope sheet is registered', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor, registered: false);
    Sanctum::actingAs($actor);

    $this->postJson('/api/estimates', draftPayload($claim))->assertJsonValidationErrors('claim_uuid');

    // Started but never registered: there is no PDF yet.
    $sheet = new ScopeSheet;
    $sheet->claim_id = $claim->id;
    $sheet->generated_by = $actor->id;
    $sheet->save();
    $this->postJson('/api/estimates', draftPayload($claim))->assertJsonValidationErrors('claim_uuid');
    expect(Estimate::query()->count())->toBe(0);

    $sheet->delete();
    registeredScopeSheet($claim, $actor);
    $this->postJson('/api/estimates', draftPayload($claim))->assertCreated();
});

it('never issues a deleted number again', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    $uuid = filedEstimate($actor, $claim);
    $this->deleteJson("/api/estimates/{$uuid}")->assertNoContent();

    $this->postJson('/api/estimates', draftPayload($claim))->assertCreated()->assertJsonPath('summary.number', 'CLM-100-E2');
});

it('keeps the line text and price when the product changes', function (): void {
    $actor = estimator();
    $product = Product::factory()->create(['product_name' => 'Air mover', 'price' => '30.00']);
    $uuid = filedEstimate($actor, estimateClaim($actor), ['items' => [
        ['product_uuid' => $product->uuid, 'name' => 'Air mover', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 30],
    ]]);
    $product->update(['product_name' => 'Renamed', 'price' => '99.00']);
    $product->delete();

    $this->getJson("/api/estimates/{$uuid}")
        ->assertOk()
        ->assertJsonPath('items.0.product_uuid', $product->uuid)
        ->assertJsonPath('items.0.name', 'Air mover')
        ->assertJsonPath('items.0.unit_price', '30.00');
});

it('answers 422 to invalid input', function (array $overrides, string $field): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    Sanctum::actingAs($actor);

    $this->postJson('/api/estimates', draftPayload($claim, $overrides))->assertJsonValidationErrors($field);
    expect(Estimate::query()->count())->toBe(0);
})->with([
    'no type' => [['type' => null], 'type'],
    'rate over 100' => [['tax_percent' => 101], 'tax_percent'],
    'negative deductible' => [['deductible' => -1], 'deductible'],
    'zero quantity' => [['items' => [['name' => 'x', 'unit' => 'EA', 'quantity' => 0, 'unit_price' => 1]]], 'items.0.quantity'],
    'three decimals' => [['items' => [['name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1.005]]], 'items.0.unit_price'],
    'line too large' => [['items' => [['name' => 'x', 'unit' => 'EA', 'quantity' => 1000000, 'unit_price' => 1000000]]], 'items.0.quantity'],
    'depreciation over the line' => [['items' => [['name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 5, 'depreciation' => 6]]], 'items.0.depreciation'],
    'unknown product' => [['items' => [['product_uuid' => '01900000-0000-7000-8000-000000000000', 'name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1]]], 'items.0.product_uuid'],
    'unknown line key' => [['items' => [['name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1, 'amount' => 999]]], 'items.0'],
    'too many lines' => [['items' => array_fill(0, 301, ['name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1])], 'items'],
]);

it('keeps another estimator out of a claim that is not theirs', function (): void {
    $owner = estimator();
    $claim = estimateClaim($owner);
    $uuid = filedEstimate($owner, $claim);
    Sanctum::actingAs(estimator());

    $this->postJson('/api/estimates', draftPayload($claim))->assertForbidden();
    $this->getJson("/api/estimates/{$uuid}")->assertForbidden();
    $this->getJson("/api/estimates/{$uuid}/pdf")->assertForbidden();
    $this->putJson("/api/estimates/{$uuid}", ['items' => []])->assertForbidden();
    $this->deleteJson("/api/estimates/{$uuid}")->assertForbidden();
    $this->postJson("/api/estimates/{$uuid}/send")->assertForbidden();
    $this->getJson('/api/estimates')->assertOk()->assertJsonPath('total', 0);
    $this->postJson('/api/estimates/bulk-delete', ['uuids' => [$uuid]])->assertOk();
    expect(Estimate::query()->count())->toBe(1);
});

it('hides the estimates of a deleted claim', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    $uuid = filedEstimate($actor, $claim);
    $claim->delete();

    $this->getJson("/api/estimates/{$uuid}")->assertNotFound();
    $this->getJson('/api/estimates')->assertJsonPath('total', 0);
    $this->postJson('/api/estimates', draftPayload($claim))->assertNotFound();
});

it('replaces the lines of a draft and refuses a stale save', function (): void {
    $actor = estimator();
    $uuid = filedEstimate($actor, estimateClaim($actor));
    $seen = $this->getJson("/api/estimates/{$uuid}")->json('summary.updated_at');
    $this->travel(5)->seconds();
    $payload = ['updated_at' => $seen, 'items' => [['name' => 'Only', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 80]]];

    // Absent header fields keep their value: 80 + 8 + 8, no taxable line.
    $this->putJson("/api/estimates/{$uuid}", $payload)->assertOk()->assertJsonPath('total', '96.00')->assertJsonCount(1, 'items');
    $this->putJson("/api/estimates/{$uuid}", $payload)->assertJsonValidationErrors('updated_at');
});

it('locks an estimate once it is sent, and reopens it', function (): void {
    $actor = estimator();
    $uuid = filedEstimate($actor, estimateClaim($actor));
    $this->postJson("/api/estimates/{$uuid}/send")->assertOk()->assertJsonPath('summary.status', 'sent');

    $this->putJson("/api/estimates/{$uuid}", ['items' => []])->assertJsonValidationErrors('status');
    $this->deleteJson("/api/estimates/{$uuid}")->assertJsonValidationErrors('status');
    $this->postJson("/api/estimates/{$uuid}/reopen")->assertOk()->assertJsonPath('summary.status', 'draft')->assertJsonPath('sent_at', null);
});

it('does not let the author approve, and makes approval final', function (): void {
    $writer = estimator();
    $uuid = filedEstimate($writer, estimateClaim($writer));
    $this->postJson("/api/estimates/{$uuid}/send")->assertOk();
    $this->postJson("/api/estimates/{$uuid}/approve")->assertForbidden();

    Sanctum::actingAs($boss = approver());
    $this->postJson("/api/estimates/{$uuid}/approve", ['updated_at' => seenVersion($uuid)])->assertOk()
        ->assertJsonPath('summary.status', 'approved')
        ->assertJsonPath('decided_by', trim($boss->first_name.' '.$boss->last_name));
    $this->postJson("/api/estimates/{$uuid}/reject")->assertJsonValidationErrors('status');

    Sanctum::actingAs($writer);
    $this->postJson("/api/estimates/{$uuid}/reopen")->assertJsonValidationErrors('status');
    $this->putJson("/api/estimates/{$uuid}", ['items' => []])->assertJsonValidationErrors('status');
    $this->deleteJson("/api/estimates/{$uuid}")->assertJsonValidationErrors('status');
    $this->postJson('/api/estimates/bulk-delete', ['uuids' => [$uuid]])->assertOk();
    expect(Estimate::query()->sole()->status)->toBe(EstimateStatus::Approved);
});

it('does not let the author sign off their own estimate, even holding the approve permission', function (string $move): void {
    $author = estimator([...writerPermissions(), PermissionName::ApproveEstimate, PermissionName::ManageAllClaim]);
    $uuid = filedEstimate($author, estimateClaim($author));
    $this->postJson("/api/estimates/{$uuid}/send")->assertOk();

    $this->postJson("/api/estimates/{$uuid}/{$move}", ['updated_at' => seenVersion($uuid)])->assertJsonValidationErrors('status');
    expect(Estimate::query()->sole()->status)->toBe(EstimateStatus::Sent);

    // Someone else can.
    Sanctum::actingAs(approver());
    $this->postJson("/api/estimates/{$uuid}/{$move}", ['updated_at' => seenVersion($uuid)])->assertOk();
})->with(['approve', 'reject']);

it('decides only on the version the approver sends back', function (string $move): void {
    $writer = estimator();
    $uuid = filedEstimate($writer, estimateClaim($writer));
    $this->postJson("/api/estimates/{$uuid}/send")->assertOk();
    Sanctum::actingAs(approver());

    $this->postJson("/api/estimates/{$uuid}/{$move}")->assertJsonValidationErrors('updated_at');
    $this->postJson("/api/estimates/{$uuid}/{$move}", ['updated_at' => '2020-01-01T00:00:00+00:00'])->assertJsonValidationErrors('updated_at');
    expect(Estimate::query()->sole()->status)->toBe(EstimateStatus::Sent);
})->with(['approve', 'reject']);

it('opens nothing on a claim deleted while the request ran', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    $payload = draftPayload($claim);
    Sanctum::actingAs($actor);

    // The claim is reached, then deleted before the action takes its lock.
    $real = app(ClaimDirectory::class);
    $this->mock(ClaimDirectory::class)
        ->shouldReceive('reach')
        ->once()
        ->andReturnUsing(static function (int $actorId, string $claimUuid) use ($real, $claim): ClaimHeading {
            $heading = $real->reach($actorId, $claimUuid);
            $claim->delete();

            return $heading;
        });

    $this->postJson('/api/estimates', $payload)->assertNotFound();
    expect(Estimate::query()->withTrashed()->count())->toBe(0);
});

it('prints lines in their saved order, under the heading they belong to', function (): void {
    $actor = estimator();
    $line = static fn (string $name, ?string $section): array => ['section' => $section, 'name' => $name, 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1];
    filedEstimate($actor, estimateClaim($actor), ['items' => [
        $line('Drywall', 'Kitchen'), $line('Labor', null), $line('Paint', 'Kitchen'), $line('Trim', 'Hall'),
    ]]);
    $estimate = Estimate::query()->withDetailRelations()->sole();

    $html = view('exports.estimate', [
        'estimate' => EstimateDetailData::fromModel($estimate),
        'date' => '12/20/2026',
        'billTo' => ['name' => 'Rosa Delgado', 'lines' => []],
        'claimFacts' => [],
    ])->render();
    $at = static fn (string $needle): int => (int) strpos($html, $needle);

    // Kitchen, Drywall, Other, Labor, Kitchen again, Paint, Hall, Trim: nothing is pulled up or merged.
    expect(substr_count($html, 'colspan="7">Kitchen'))->toBe(2)
        ->and(substr_count($html, 'colspan="7">Other'))->toBe(1)
        ->and($at('Drywall'))->toBeLessThan($at('colspan="7">Other'))
        ->and($at('colspan="7">Other'))->toBeLessThan($at('Labor'))
        ->and($at('Labor'))->toBeLessThan($at('Paint'))
        ->and($at('Paint'))->toBeLessThan($at('colspan="7">Hall'))
        ->and($at('colspan="7">Hall'))->toBeLessThan($at('Trim'));
});

it('does not send an estimate without lines, nor approve a draft', function (): void {
    $writer = estimator();
    $uuid = filedEstimate($writer, estimateClaim($writer), ['items' => []]);

    $this->postJson("/api/estimates/{$uuid}/send")->assertJsonValidationErrors('status');
    Sanctum::actingAs(approver());
    $this->postJson("/api/estimates/{$uuid}/approve")->assertJsonValidationErrors('status');
});

it('adds a supplement only to an approved original, without a second deductible', function (): void {
    $writer = estimator();
    $claim = estimateClaim($writer);
    $draft = filedEstimate($writer, $claim);
    $line = [['name' => 'Hidden damage', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 100]];
    $supplement = ['claim_uuid' => $claim->uuid, 'parent_uuid' => $draft, 'items' => $line];
    $this->postJson('/api/estimates', $supplement)->assertJsonValidationErrors('parent_uuid');

    $original = approvedEstimate($writer, $claim);
    Sanctum::actingAs($writer);
    $supplement['parent_uuid'] = $original;

    $this->postJson('/api/estimates', [...$supplement, 'deductible' => 10])->assertJsonValidationErrors('deductible');
    // Type and rates come from the original: 100 + 10 + 10.
    $this->postJson('/api/estimates', [...$supplement, 'type' => 'reconstruction'])->assertCreated()
        ->assertJsonPath('summary.parent_uuid', $original)
        ->assertJsonPath('summary.type', 'mitigation')
        ->assertJsonPath('total', '120.00');
});

it('filters, searches and sorts the list without a query per row', function (): void {
    $actor = estimator();
    filedEstimate($actor, estimateClaim($actor, 'CLM-100'));
    filedEstimate($actor, estimateClaim($actor, 'CLM-200'), ['type' => 'reconstruction']);

    $this->getJson('/api/estimates?type=reconstruction')->assertJsonPath('total', 1)->assertJsonPath('data.0.claim_reference', 'CLM-200');
    $this->getJson('/api/estimates?search=CLM-100')->assertJsonPath('total', 1);
    $this->getJson('/api/estimates?search=Rosa')->assertJsonPath('total', 2);
    $this->getJson('/api/estimates?status=approved')->assertJsonPath('total', 0);
    $this->getJson('/api/estimates?created_from=2999-01-01')->assertJsonPath('total', 0);
    $this->getJson('/api/estimates?sort=password')->assertJsonValidationErrors('sort');

    $queries = static function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        test()->getJson('/api/estimates?sort=-total')->assertOk();

        return count(DB::getQueryLog());
    };
    $forTwo = $queries();
    filedEstimate($actor, estimateClaim($actor, 'CLM-300'));
    filedEstimate($actor, estimateClaim($actor, 'CLM-400'));

    expect($queries())->toBeLessThanOrEqual($forTwo);
});

it('deletes and restores in bulk', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    $uuids = [filedEstimate($actor, $claim), filedEstimate($actor, $claim)];

    $this->postJson('/api/estimates/bulk-delete', ['uuids' => $uuids])->assertOk()->assertJsonPath('affected', 2);
    $this->getJson('/api/estimates?trashed=true')->assertJsonPath('total', 2);
    $this->postJson('/api/estimates/bulk-restore', ['uuids' => $uuids])->assertOk()->assertJsonPath('affected', 2);
    $this->getJson('/api/estimates')->assertJsonPath('total', 2);
});

it('restores one deleted estimate', function (): void {
    $actor = estimator();
    $uuid = filedEstimate($actor, estimateClaim($actor));
    $this->deleteJson("/api/estimates/{$uuid}")->assertNoContent();

    $this->postJson("/api/estimates/{$uuid}/restore")->assertOk()->assertJsonPath('summary.deleted_at', null);
    $this->postJson("/api/estimates/{$uuid}/restore")->assertNotFound();
});

it('exports the list in every format and neutralises formulas', function (string $format): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    Customer::query()->whereKey($claim->customer_id)->update(['first_name' => '=HYPERLINK("x")']);
    filedEstimate($actor, $claim);

    $response = $this->get("/api/estimates/export/{$format}")->assertOk();
    // The export adapter puts a timestamp in front of the name.
    expect($response->headers->get('content-disposition'))->toContain("-estimates.{$format}");

    if ($format === 'csv') {
        expect($response->streamedContent())->toContain("'=HYPERLINK")->toContain('187');
    }
})->with(['csv', 'xlsx', 'pdf']);

it('prints one estimate as a PDF', function (): void {
    $actor = estimator();
    $uuid = filedEstimate($actor, estimateClaim($actor), ['notes' => '<script>alert(1)</script>']);

    $response = $this->get("/api/estimates/{$uuid}/pdf")->assertOk();

    expect($response->headers->get('content-disposition'))->toContain('-estimate-clm-100-e1.pdf')
        ->and($response->getContent())->toStartWith('%PDF');
});

it('prints the office\'s claim number on the estimate, not the insurer\'s', function (): void {
    $actor = estimator();
    $claim = estimateClaim($actor);
    $claim->update(['claim_number' => 'INS-77']);
    $uuid = filedEstimate($actor, $claim);

    $this->mock(ExportPort::class)->shouldReceive('pdf')->once()
        ->withArgs(fn (string $filename, string $view, array $data): bool => $data['claimFacts']['Claim no.'] === 'CLM-100')
        ->andReturn(response('%PDF'));

    $this->get("/api/estimates/{$uuid}/pdf")->assertOk();
});

it('relates the models from both sides', function (): void {
    $writer = estimator();
    $claim = estimateClaim($writer);
    $product = Product::factory()->create();
    $original = approvedEstimate($writer, $claim);
    Sanctum::actingAs($writer);
    $this->postJson('/api/estimates', draftPayload($claim, ['parent_uuid' => $original, 'deductible' => 0, 'items' => [
        ['product_uuid' => $product->uuid, 'name' => 'x', 'unit' => 'EA', 'quantity' => 1, 'unit_price' => 1],
    ]]))->assertCreated();

    $parent = Estimate::query()->where('uuid', $original)->with(['claim.estimates', 'supplements.items.estimate', 'creator', 'decider'])->sole();

    expect($parent->claim?->getRelation('estimates'))->toHaveCount(2)
        ->and($parent->supplements)->toHaveCount(1)
        ->and($parent->supplements->first()?->items->first()?->estimate->uuid)->toBe($parent->supplements->first()?->uuid)
        ->and($product->load('estimateItems')->getRelation('estimateItems'))->toHaveCount(1)
        ->and($writer->load('createdEstimates')->getRelation('createdEstimates'))->toHaveCount(2)
        ->and($parent->decider?->load('decidedEstimates')->getRelation('decidedEstimates'))->toHaveCount(1);
});

it('audits the changes without the free text', function (): void {
    $actor = estimator();
    filedEstimate($actor, estimateClaim($actor), ['notes' => 'Client keeps a safe in the hall']);

    $log = Activity::query()->where('log_name', 'estimate')->get();

    expect($log)->not->toBeEmpty()
        ->and($log->toJson())->not->toContain('safe in the hall')->not->toContain('Drywall');
});
