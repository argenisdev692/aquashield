<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\DocumentTemplates\Models\DocumentTemplate;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;

uses(RefreshDatabase::class);

/*
 * Who sees which adjuster template, with the grants the seeder really gives.
 */
beforeEach(function (): void {
    Storage::fake('r2_private');
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->michael = userWithRole('PUBLIC_ADJUSTER');
    $this->rafael = userWithRole('PUBLIC_ADJUSTER');
    $this->mine = DocumentTemplateAdjuster::factory()->create(['public_adjuster_id' => $this->michael->id, 'template_type_adjuster' => 'Agreement']);
    $this->theirs = DocumentTemplateAdjuster::factory()->create(['public_adjuster_id' => $this->rafael->id, 'template_type_adjuster' => 'LOR']);
    Storage::disk('r2_private')->put($this->mine->template_path_adjuster, '%PDF-1.7');
});

function userWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::query()->where('name', $role)->where('guard_name', 'web')->firstOrFail());

    return $user;
}

it('lists only the adjuster\'s own templates, whatever the filters say', function (): void {
    $this->actingAs($this->michael);
    $list = fn (string $query = '') => $this->getJson('/api/document-template-adjusters'.$query)->assertOk();

    $list()->assertJsonPath('total', 1)->assertJsonPath('data.0.uuid', $this->mine->uuid);
    $list('?public_adjuster='.$this->rafael->uuid)->assertJsonPath('total', 0);
    $list('?type=LOR')->assertJsonPath('total', 0);
    $list('?trashed=1')->assertJsonPath('total', 0);
});

it('lets the adjuster view and download its own', function (): void {
    $this->actingAs($this->michael);

    $this->get("/document-template-adjusters/{$this->mine->uuid}/download")->assertRedirect();
    $this->get("/document-template-adjusters/{$this->mine->uuid}")->assertOk();
    $this->getJson("/api/document-template-adjusters/{$this->mine->uuid}")
        ->assertOk()
        ->assertJsonPath('data.public_adjuster.value', $this->michael->uuid);
    $this->getJson("/api/document-template-adjusters/{$this->mine->uuid}/download")->assertOk();
});

it('answers 403 for another adjuster\'s template', function (): void {
    $this->actingAs($this->michael);

    $this->get("/document-template-adjusters/{$this->theirs->uuid}")->assertForbidden();
    $this->get("/document-template-adjusters/{$this->theirs->uuid}/download")->assertForbidden();
    $this->getJson("/api/document-template-adjusters/{$this->theirs->uuid}")->assertForbidden();
    $this->getJson("/api/document-template-adjusters/{$this->theirs->uuid}/download")->assertForbidden();
});

it('lets the adjuster change and export nothing', function (): void {
    $base = '/api/document-template-adjusters';
    $uuid = $this->mine->uuid;
    $this->actingAs($this->michael);

    $this->post($base, ['file' => UploadedFile::fake()->createWithContent('a.pdf', '%PDF-1.7')], ['Accept' => 'application/json'])->assertForbidden();
    $this->putJson("{$base}/{$uuid}", ['template_name' => 'x'])->assertForbidden();
    $this->deleteJson("{$base}/{$uuid}")->assertForbidden();
    $this->postJson("{$base}/{$uuid}/restore")->assertForbidden();
    $this->postJson("{$base}/bulk-delete", ['uuids' => [$uuid]])->assertForbidden();
    $this->postJson("{$base}/bulk-restore", ['uuids' => [$uuid]])->assertForbidden();
    $this->getJson("{$base}/export/csv")->assertForbidden();
});

/*
 * The owner rule lifts with UPDATE alone. A role given export, delete or restore
 * without it must still be held to its own rows.
 */
it('limits an owner who may export to its own rows', function (): void {
    $this->mine->update(['template_name_adjuster' => 'Michael terms']);
    $this->theirs->update(['template_name_adjuster' => 'Rafael terms']);
    $this->michael->givePermissionTo('EXPORT_DOCUMENT_TEMPLATE_ADJUSTER');

    $csv = $this->actingAs($this->michael)->get('/api/document-template-adjusters/export/csv')->assertOk()->streamedContent();

    expect($csv)->toContain('Michael terms')->not->toContain('Rafael terms');
});

it('limits an owner who may delete to its own rows', function (): void {
    $this->michael->givePermissionTo(['DELETE_DOCUMENT_TEMPLATE_ADJUSTER', 'BULK_DELETE_DOCUMENT_TEMPLATE_ADJUSTER']);
    $base = '/api/document-template-adjusters';
    $this->actingAs($this->michael);

    $this->deleteJson("{$base}/{$this->theirs->uuid}")->assertNotFound();
    $this->postJson("{$base}/bulk-delete", ['uuids' => [$this->mine->uuid, $this->theirs->uuid]])
        ->assertOk()
        ->assertJsonPath('affected', 1);

    expect($this->theirs->fresh()?->trashed())->toBeFalse()
        ->and($this->mine->fresh()?->trashed())->toBeTrue();
});

it('limits an owner who may restore to its own rows', function (): void {
    $this->michael->givePermissionTo(['RESTORE_DOCUMENT_TEMPLATE_ADJUSTER', 'BULK_RESTORE_DOCUMENT_TEMPLATE_ADJUSTER']);
    $this->mine->delete();
    $this->theirs->delete();
    $base = '/api/document-template-adjusters';
    $this->actingAs($this->michael);

    $this->postJson("{$base}/{$this->theirs->uuid}/restore")->assertNotFound();
    $this->postJson("{$base}/bulk-restore", ['uuids' => [$this->mine->uuid, $this->theirs->uuid]])
        ->assertOk()
        ->assertJsonPath('affected', 1);

    expect($this->theirs->fresh()?->trashed())->toBeTrue()
        ->and($this->mine->fresh()?->trashed())->toBeFalse();
});

it('keeps the company and alliance templates away from the adjuster', function (): void {
    $company = DocumentTemplate::factory()->create();
    $alliance = DocumentTemplateAlliance::factory()->create();
    $this->actingAs($this->michael);

    $this->getJson('/api/document-templates')->assertForbidden();
    $this->getJson("/api/document-templates/{$company->uuid}/download")->assertForbidden();
    $this->getJson('/api/document-template-alliances')->assertForbidden();
    $this->getJson("/api/document-template-alliances/{$alliance->uuid}/download")->assertForbidden();
});

it('gives the adjuster\'s screen neither other adjusters nor their types', function (): void {
    $this->actingAs($this->michael)->get('/document-template-adjusters')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('DocumentTemplateAdjusters/Index', false)
        ->where('templates.total', 1)
        ->where('types', ['Agreement'])
        ->where('canCreate', false)
        ->missing('publicAdjusters'));
});

it('lets ADMIN see every adjuster and pick one', function (): void {
    $this->actingAs(userWithRole('ADMIN'));

    // Web first: an API request leaves sanctum as the default guard for the rest of the test.
    $this->get('/document-template-adjusters')->assertInertia(fn (Assert $page) => $page
        ->component('DocumentTemplateAdjusters/Index', false)
        ->has('publicAdjusters', 2));

    $this->getJson('/api/document-template-adjusters')->assertOk()->assertJsonPath('total', 2);
    $this->getJson("/api/document-template-adjusters/{$this->theirs->uuid}/download")->assertOk();
});

it('assigns a template to a public adjuster only', function (): void {
    $admin = userWithRole('ADMIN');
    $this->actingAs($admin);

    $this->putJson("/api/document-template-adjusters/{$this->mine->uuid}", ['public_adjuster_uuid' => $admin->uuid])
        ->assertStatus(422)
        ->assertJsonValidationErrors('public_adjuster_uuid');

    // Rafael already has a document.
    $this->putJson("/api/document-template-adjusters/{$this->mine->uuid}", ['public_adjuster_uuid' => $this->rafael->uuid])
        ->assertStatus(422)
        ->assertJsonValidationErrors('public_adjuster_uuid');

    $free = userWithRole('PUBLIC_ADJUSTER');
    $this->putJson("/api/document-template-adjusters/{$this->mine->uuid}", ['public_adjuster_uuid' => $free->uuid])
        ->assertOk()
        ->assertJsonPath('data.public_adjuster.value', $free->uuid);

    $this->actingAs($this->michael)->getJson('/api/document-template-adjusters')->assertJsonPath('total', 0);
});

it('keeps a template editable after its adjuster was deactivated', function (): void {
    $this->michael->delete();

    $this->actingAs(userWithRole('ADMIN'))
        ->putJson("/api/document-template-adjusters/{$this->mine->uuid}", [
            'template_name' => 'Renamed',
            'public_adjuster_uuid' => $this->michael->uuid,
        ])
        ->assertOk()
        ->assertJsonPath('data.template_name', 'Renamed');
});
