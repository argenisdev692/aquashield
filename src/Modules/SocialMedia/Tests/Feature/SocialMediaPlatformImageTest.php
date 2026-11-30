<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Modules\SocialMedia\Application\DTOs\SocialMediaPlatformImageData;
use Modules\SocialMedia\Application\Ports\SocialMediaAssetRendererPort;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaContentEloquentModel;
use Tests\TestCase;

class SocialMediaPlatformImageTest extends TestCase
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

    private function contentWithConcept(): SocialMediaContentEloquentModel
    {
        return SocialMediaContentEloquentModel::factory()->ready()->create([
            'platforms' => [
                'linkedin' => [
                    'platform' => 'linkedin',
                    'adapted_content' => 'Keep this copy',
                    'character_count' => 14,
                    'hashtags' => ['#keep'],
                    'is_thread' => false,
                    'thread_tweets' => [],
                    'image_url' => 'https://cdn.example.test/old.png',
                    'image_prompt' => 'Old prompt',
                    'image_concept' => [
                        'title' => 'Storm season',
                        'visual' => 'A roof under rain',
                        'route' => 'a',
                        'svg_steps' => [],
                    ],
                ],
            ],
        ]);
    }

    public function test_a_platform_image_can_be_regenerated_without_touching_copy(): void
    {
        $admin = $this->superAdmin();
        $content = $this->contentWithConcept();

        $renderer = Mockery::mock(SocialMediaAssetRendererPort::class);
        $renderer->shouldReceive('regeneratePlatformImage')
            ->once()
            ->andReturn(new SocialMediaPlatformImageData(
                path: 'social-media/ai/linkedin/new.png',
                url: 'https://cdn.example.test/new.png',
                prompt: 'New prompt',
            ));
        $this->app->instance(SocialMediaAssetRendererPort::class, $renderer);

        $this->actingAs($admin)
            ->postJson("/social-media/{$content->uuid}/platforms/linkedin/image", [
                'image_mode' => 'full',
            ])
            ->assertOk()
            ->assertJsonPath('data.platforms.0.image_url', 'https://cdn.example.test/new.png');

        $content->refresh();
        $linkedin = $content->platforms['linkedin'];

        $this->assertSame('https://cdn.example.test/new.png', $linkedin['image_url']);
        $this->assertSame('New prompt', $linkedin['image_prompt']);
        $this->assertSame('Keep this copy', $linkedin['adapted_content']);
        $this->assertSame(['#keep'], $linkedin['hashtags']);
    }

    public function test_users_without_update_permission_are_forbidden(): void
    {
        $user = User::factory()->create();
        $user->assignRole('USER');
        $content = $this->contentWithConcept();

        $this->actingAs($user)
            ->postJson("/social-media/{$content->uuid}/platforms/linkedin/image", [
                'image_mode' => 'full',
            ])
            ->assertForbidden();
    }

    public function test_invalid_mode_and_platform_are_rejected(): void
    {
        $content = $this->contentWithConcept();

        $this->actingAs($this->superAdmin())
            ->postJson("/social-media/{$content->uuid}/platforms/linkedin/image", [
                'image_mode' => 'none',
            ])
            ->assertStatus(422);

        $this->actingAs($this->superAdmin())
            ->postJson("/social-media/{$content->uuid}/platforms/myspace/image", [
                'image_mode' => 'full',
            ])
            ->assertStatus(422);
    }
}
