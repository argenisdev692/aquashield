<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaContentEloquentModel;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaExportEloquentModel;
use Modules\SocialMedia\Infrastructure\Queue\GenerateSocialMediaContentPdfExportJob;
use Shared\Domain\Ports\StoragePort;
use Shared\Infrastructure\Export\DomPdfExportAdapter;
use Tests\TestCase;

class SocialMediaExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('SUPER_ADMIN');

        return $admin;
    }

    public function test_guest_cannot_queue_an_export(): void
    {
        $this->postJson('/social-media/exports/pdf', [])->assertUnauthorized();
    }

    public function test_user_without_export_permission_is_forbidden(): void
    {
        $user = User::factory()->create();
        $user->assignRole('USER');

        $this->actingAs($user)
            ->postJson('/social-media/exports/pdf', [])
            ->assertForbidden();
    }

    public function test_an_export_is_queued_for_the_caller(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->postJson('/social-media/exports/pdf', ['search' => 'storm', 'status' => 'ready'])
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued');

        $this->assertDatabaseHas('social_media_exports', [
            'user_id' => $admin->id,
            'status' => 'queued',
        ]);

        Queue::assertPushed(GenerateSocialMediaContentPdfExportJob::class);
    }

    public function test_an_export_is_visible_only_to_its_owner(): void
    {
        $owner = $this->superAdmin();
        $other = $this->superAdmin();
        $export = SocialMediaExportEloquentModel::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)
            ->getJson("/social-media/exports/{$export->uuid}")
            ->assertOk()
            ->assertJsonPath('data.status', 'queued');

        $this->actingAs($other)
            ->getJson("/social-media/exports/{$export->uuid}")
            ->assertNotFound();
    }

    public function test_a_completed_export_download_resolves_a_fresh_signed_url(): void
    {
        $owner = $this->superAdmin();
        $other = $this->superAdmin();
        $export = SocialMediaExportEloquentModel::factory()->create([
            'user_id' => $owner->id,
            'status' => 'completed',
            'path' => 'social-media/exports/completed.pdf',
        ]);

        $storage = Mockery::mock(StoragePort::class);
        $storage->shouldReceive('temporaryUrl')
            ->once()
            ->with('social-media/exports/completed.pdf', Mockery::type(\DateTimeInterface::class))
            ->andReturn('https://cdn.example.test/completed.pdf');
        $this->app->instance(StoragePort::class, $storage);

        $this->actingAs($owner)
            ->get("/social-media/exports/{$export->uuid}/download")
            ->assertRedirect('https://cdn.example.test/completed.pdf');

        $this->actingAs($other)
            ->get("/social-media/exports/{$export->uuid}/download")
            ->assertNotFound();
    }

    public function test_an_unfinished_export_cannot_be_downloaded(): void
    {
        $owner = $this->superAdmin();
        $export = SocialMediaExportEloquentModel::factory()->create([
            'user_id' => $owner->id,
            'status' => 'queued',
        ]);

        $this->actingAs($owner)
            ->get("/social-media/exports/{$export->uuid}/download")
            ->assertNotFound();
    }

    public function test_the_export_job_stores_a_private_pdf_and_completes(): void
    {
        $owner = $this->superAdmin();
        $export = SocialMediaExportEloquentModel::factory()->create([
            'user_id' => $owner->id,
            'filters' => [],
        ]);

        SocialMediaContentEloquentModel::factory()->ready()->create();

        $storage = Mockery::mock(StoragePort::class);
        $storage->shouldReceive('put')
            ->once()
            ->andReturn('social-media/exports/'.$export->uuid.'.pdf');

        (new GenerateSocialMediaContentPdfExportJob($export->uuid))
            ->handle($storage, new DomPdfExportAdapter);

        $export->refresh();

        $this->assertSame('completed', $export->status);
        $this->assertSame('social-media/exports/'.$export->uuid.'.pdf', $export->path);
        $this->assertNotNull($export->expires_at);
    }

    public function test_expired_exports_are_pruned_with_their_private_file(): void
    {
        $expired = SocialMediaExportEloquentModel::factory()->create([
            'status' => 'completed',
            'path' => 'social-media/exports/expired.pdf',
            'expires_at' => now()->subDay(),
        ]);
        $fresh = SocialMediaExportEloquentModel::factory()->create([
            'status' => 'completed',
            'path' => 'social-media/exports/fresh.pdf',
            'expires_at' => now()->addDay(),
        ]);

        $storage = Mockery::mock(StoragePort::class);
        $storage->shouldReceive('delete')
            ->once()
            ->with('social-media/exports/expired.pdf')
            ->andReturnTrue();
        $this->app->instance(StoragePort::class, $storage);

        $this->artisan('social-media:prune-exports')->assertSuccessful();

        $this->assertDatabaseMissing('social_media_exports', ['uuid' => $expired->uuid]);
        $this->assertDatabaseHas('social_media_exports', ['uuid' => $fresh->uuid]);
    }
}
