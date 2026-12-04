<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\LeadAppointment\Domain\Enums\LeadStatus;
use Modules\LeadAppointment\Infrastructure\Persistence\Eloquent\Models\Lead;
use Modules\LeadAppointment\Tests\Support\LeadAppointmentFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    LeadAppointmentFixtures::seedPermissions();
    $this->admin = LeadAppointmentFixtures::superAdmin();
});

/** @param array<string, mixed> $attributes */
function summaryLead(array $attributes = []): Lead
{
    $lead = LeadAppointmentFixtures::lead();
    $lead->forceFill(['status' => LeadStatus::New, 'is_spam' => false, ...$attributes])->save();

    return $lead;
}

it('returns 401 to a guest and 403 without the lead permission', function (): void {
    $this->getJson('/leads/new-summary')->assertUnauthorized();

    $this->actingAs(User::factory()->create())
        ->getJson('/leads/new-summary')
        ->assertForbidden();
});

it('counts only live, non-spam leads still in the new stage', function (): void {
    $waiting = summaryLead(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
    summaryLead(['status' => LeadStatus::Contacted]);
    summaryLead(['is_spam' => true]);
    summaryLead()->delete();

    $this->actingAs($this->admin)
        ->getJson('/leads/new-summary')
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('latest.0.uuid', $waiting->uuid)
        ->assertJsonPath('latest.0.full_name', 'Ada Lovelace')
        ->assertJsonMissingPath('latest.0.email')
        ->assertJsonMissingPath('latest.0.phone');
});

it('previews at most five while counting them all', function (): void {
    foreach (range(1, 7) as $ignored) {
        summaryLead();
    }

    $this->actingAs($this->admin)
        ->getJson('/leads/new-summary')
        ->assertJsonPath('count', 7)
        ->assertJsonCount(5, 'latest');
});

it('does not let the polled bell keep an idle session alive', function (): void {
    $before = now()->getTimestamp() - 100;

    $this->actingAs($this->admin)
        ->withSession(['auth.last_activity_at' => $before])
        ->getJson('/leads/new-summary')
        ->assertOk()
        ->assertSessionHas('auth.last_activity_at', $before);
});
