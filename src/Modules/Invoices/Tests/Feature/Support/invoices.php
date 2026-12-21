<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Modules\Claims\Models\Claim;
use Shared\Domain\Enums\Permission as PermissionName;

require_once __DIR__.'/../../../../Estimates/Tests/Feature/Support/estimates.php';

/** Writes estimates and bills the claims they referred. */
function biller(): User
{
    return estimator([
        ...writerPermissions(),
        PermissionName::ViewAnyInvoice, PermissionName::ViewInvoice, PermissionName::CreateInvoice,
        PermissionName::UpdateInvoice, PermissionName::DeleteInvoice, PermissionName::RestoreInvoice,
        PermissionName::BulkDeleteInvoice, PermissionName::BulkRestoreInvoice, PermissionName::ExportInvoice,
    ]);
}

/**
 * A claim with an approved estimate, and the biller signed in.
 *
 * @return array{User, Claim, string} the actor, the claim and the estimate's uuid
 */
function invoiceReadyClaim(string $reference = 'CLM-100'): array
{
    $actor = biller();
    $claim = estimateClaim($actor, $reference);
    $estimate = approvedEstimate($actor, $claim);
    Sanctum::actingAs($actor);

    return [$actor, $claim, $estimate];
}

/** A draft invoice filed through the API with what the estimate and claim give. */
function filedInvoice(Claim $claim, string $estimateUuid, array $overrides = []): string
{
    return (string) test()
        ->postJson('/api/invoices', ['claim_uuid' => $claim->uuid, 'estimate_uuid' => $estimateUuid, ...$overrides])
        ->assertCreated()
        ->json('summary.uuid');
}

/** The `updated_at` a client read, which a final move has to send back. */
function seenInvoice(string $uuid): string
{
    return (string) test()->getJson("/api/invoices/{$uuid}")->json('summary.updated_at');
}
