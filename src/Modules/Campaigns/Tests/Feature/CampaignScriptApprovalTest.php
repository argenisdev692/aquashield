<?php

declare(strict_types=1);

namespace Modules\Campaigns\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Tests\TestCase;

/**
 * Approval gate 1: the human sign-off that authorises expensive asset work.
 *
 * The contract under test is version-awareness, not "a boolean got flipped":
 * an approval names one script revision, and editing the script closes the
 * gate again.
 */
final class CampaignScriptApprovalTest extends TestCase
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

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'headline' => 'Storm season roof inspection',
            'primary_text' => 'Free inspection for storm and hail damage in Houston.',
            'description' => 'Local restoration experts.',
            'call_to_action' => 'GET_QUOTE',
            'hashtags' => ['#roofing', '#stormdamage'],
            'lead_form_questions' => ['What is your timeline?'],
            'status' => 'script_review',
            ...$overrides,
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function campaign(array $overrides = []): CampaignEloquentModel
    {
        return CampaignEloquentModel::factory()->ready()->create($this->payload($overrides));
    }

    public function test_approving_stamps_the_current_script_revision(): void
    {
        $admin = $this->superAdmin();
        $campaign = $this->campaign();

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/approve", ['confirm' => 1])
            ->assertRedirect();

        $campaign->refresh();
        $this->assertSame(1, $campaign->script_version);
        $this->assertSame(1, $campaign->approved_script_version);
        $this->assertNotNull($campaign->approved_at);
        $this->assertSame($admin->id, $campaign->approved_by);
    }

    public function test_approval_requires_explicit_confirmation(): void
    {
        $admin = $this->superAdmin();
        $campaign = $this->campaign();

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/approve")
            ->assertSessionHasErrors('confirm');

        $campaign->refresh();
        $this->assertNull($campaign->approved_script_version);
        $this->assertNull($campaign->approved_at);
    }

    public function test_editing_the_script_bumps_the_version_and_revokes_approval(): void
    {
        $admin = $this->superAdmin();
        $campaign = $this->campaign();

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/approve", ['confirm' => 1])
            ->assertRedirect();

        $this->actingAs($admin)
            ->put("/campaigns/{$campaign->uuid}", $this->payload([
                'headline' => 'A completely different hook',
            ]))
            ->assertRedirect();

        $campaign->refresh();
        $this->assertSame(2, $campaign->script_version);
        $this->assertNull($campaign->approved_script_version);
        $this->assertNull($campaign->approved_at);
        $this->assertNull($campaign->approved_by);
    }

    public function test_reordering_hashtags_does_not_revoke_approval(): void
    {
        $admin = $this->superAdmin();
        $campaign = $this->campaign();

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/approve", ['confirm' => 1])
            ->assertRedirect();

        $this->actingAs($admin)
            ->put("/campaigns/{$campaign->uuid}", $this->payload([
                'hashtags' => ['#stormdamage', '#roofing'],
            ]))
            ->assertRedirect();

        $campaign->refresh();
        $this->assertSame(1, $campaign->script_version);
        $this->assertSame(1, $campaign->approved_script_version);
    }

    public function test_a_status_change_does_not_revoke_approval(): void
    {
        $admin = $this->superAdmin();
        $campaign = $this->campaign();

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/approve", ['confirm' => 1])
            ->assertRedirect();

        $this->actingAs($admin)
            ->put("/campaigns/{$campaign->uuid}", $this->payload(['status' => 'script_review']))
            ->assertRedirect();

        $campaign->refresh();
        $this->assertSame(1, $campaign->script_version);
        $this->assertSame(1, $campaign->approved_script_version);
    }

    public function test_a_user_without_the_review_capability_cannot_approve(): void
    {
        $plain = User::factory()->create();
        $plain->assignRole('USER');
        $campaign = $this->campaign();

        $this->actingAs($plain)
            ->post("/campaigns/{$campaign->uuid}/approve", ['confirm' => 1])
            ->assertForbidden();

        $campaign->refresh();
        $this->assertNull($campaign->approved_script_version);
    }
}
