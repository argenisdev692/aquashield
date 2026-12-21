<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Modules\Claims\Models\Claim;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetExport;
use Shared\Domain\Enums\Permission as PermissionName;

/** @return list<PermissionName> */
function writerPermissions(): array
{
    return [
        PermissionName::ViewAnyEstimate, PermissionName::ViewEstimate, PermissionName::CreateEstimate,
        PermissionName::UpdateEstimate, PermissionName::DeleteEstimate, PermissionName::RestoreEstimate,
        PermissionName::BulkDeleteEstimate, PermissionName::BulkRestoreEstimate, PermissionName::ExportEstimate,
    ];
}

/** @param list<PermissionName>|null $permissions */
function estimator(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? writerPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

function approver(): User
{
    return estimator([PermissionName::ViewEstimate, PermissionName::ApproveEstimate, PermissionName::ManageAllClaim]);
}

/** A claim ready to be estimated: its scope sheet is registered. */
function estimateClaim(User $owner, string $reference = 'CLM-100', bool $registered = true): Claim
{
    $claim = Claim::factory()->create(['user_id_ref_by' => $owner->id, 'claim_internal_id' => $reference]);
    $customer = Customer::factory()->create(['first_name' => 'Rosa', 'last_name' => 'Delgado']);
    CustomerProperty::link($customer->id, $claim->property_id, PropertyRole::Owner);
    $claim->forceFill(['customer_id' => $customer->id])->save();

    if ($registered) {
        registeredScopeSheet($claim, $owner);
    }

    return $claim;
}

function registeredScopeSheet(Claim $claim, User $author, int $revision = 1): ScopeSheet
{
    $sheet = new ScopeSheet;
    $sheet->claim_id = $claim->id;
    $sheet->generated_by = $author->id;
    $sheet->revision = $revision;
    $sheet->save();

    $export = new ScopeSheetExport;
    $export->scope_sheet_id = $sheet->id;
    $export->full_pdf_path = "scope-sheets/{$sheet->uuid}/scope-sheet.pdf";
    $export->revision = $revision;
    $export->generated_by = $author->id;
    $export->save();

    return $sheet;
}

/** @return array<string, mixed> */
function draftPayload(Claim $claim, array $overrides = []): array
{
    return [
        'claim_uuid' => $claim->uuid,
        'type' => 'mitigation',
        'overhead_percent' => 10,
        'profit_percent' => 10,
        'tax_percent' => 7,
        'deductible' => 25,
        'items' => [
            ['section' => 'Kitchen', 'name' => 'Drywall', 'description' => 'Remove and replace damaged drywall', 'unit' => 'SF', 'quantity' => 100, 'unit_price' => 1, 'depreciation' => 10, 'taxable' => true],
            ['name' => 'Labor', 'unit' => 'HR', 'quantity' => 2, 'unit_price' => 25],
        ],
        ...$overrides,
    ];
}

/** The `updated_at` a client read, which a decision has to send back. */
function seenVersion(string $uuid): string
{
    return (string) test()->getJson("/api/estimates/{$uuid}")->json('summary.updated_at');
}

/** A draft filed through the API by `$actor`. */
function filedEstimate(User $actor, Claim $claim, array $overrides = []): string
{
    Sanctum::actingAs($actor);

    return (string) test()->postJson('/api/estimates', draftPayload($claim, $overrides))->assertCreated()->json('summary.uuid');
}

function approvedEstimate(User $writer, Claim $claim): string
{
    $uuid = filedEstimate($writer, $claim);
    test()->postJson("/api/estimates/{$uuid}/send")->assertOk();
    Sanctum::actingAs(approver());
    test()->postJson("/api/estimates/{$uuid}/approve", ['updated_at' => seenVersion($uuid)])->assertOk();

    return $uuid;
}
