<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\LeadAppointment\Infrastructure\Persistence\Eloquent\Models\AvailabilityException;
use Modules\LeadAppointment\Infrastructure\Persistence\Eloquent\Models\Lead;
use Modules\LeadAppointment\Tests\Support\LeadAppointmentFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    LeadAppointmentFixtures::seedPermissions();
    $this->admin = LeadAppointmentFixtures::superAdmin();
    // 10:00 on 2026-12-10 in the company zone.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'America/Chicago'));
});

/** @return array<string, mixed> */
function leadPayload(array $overrides = []): array
{
    return [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'region' => 'houston',
        ...$overrides,
    ];
}

describe('a new lead', function (): void {
    it('refuses a follow-up date that is over', function (): void {
        $this->actingAs($this->admin)
            ->postJson('/leads', leadPayload(['follow_up_date' => '2026-12-09']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['follow_up_date' => 'Choose today or a later date.']);
    });

    it('accepts a follow-up date of today', function (): void {
        $this->actingAs($this->admin)
            ->postJson('/leads', leadPayload(['follow_up_date' => '2026-12-10']))
            ->assertCreated();
    });

    it('refuses a past inspection date while it is pending', function (): void {
        $this->actingAs($this->admin)
            ->postJson('/leads', leadPayload(['inspection_date' => '2026-12-01', 'inspection_status' => 'pending']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['inspection_date']);
    });

    it('accepts a past inspection date once it is completed', function (): void {
        $this->actingAs($this->admin)
            ->postJson('/leads', leadPayload(['inspection_date' => '2026-12-01', 'inspection_status' => 'completed']))
            ->assertCreated();
    });
});

describe('an existing lead', function (): void {
    it('refuses a follow-up date moved to a day that is over', function (): void {
        $lead = Lead::factory()->create(['follow_up_date' => '2026-12-20', 'region' => 'houston', 'state' => 'TX']);

        $this->actingAs($this->admin)
            ->putJson('/leads/'.$lead->uuid, leadPayload(['follow_up_date' => '2026-12-05']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['follow_up_date' => 'Choose today or a later date.']);

        expect($lead->refresh()->follow_up_date?->toDateString())->toBe('2026-12-20');
    });

    it('keeps a stale follow-up date while other fields change', function (): void {
        $lead = Lead::factory()->create(['follow_up_date' => '2026-11-20', 'region' => 'houston', 'state' => 'TX']);

        $this->actingAs($this->admin)
            ->putJson('/leads/'.$lead->uuid, leadPayload(['follow_up_date' => '2026-11-20', 'notes' => 'Called back']))
            ->assertOk();

        expect($lead->refresh()->notes)->toBe('Called back');
    });

    it('shows the refusal under the field on an Inertia form', function (): void {
        $lead = Lead::factory()->create(['region' => 'houston', 'state' => 'TX']);

        $this->actingAs($this->admin)
            ->from('/leads/'.$lead->uuid.'/edit')
            ->put('/leads/'.$lead->uuid, leadPayload(['follow_up_date' => '2026-12-05']))
            ->assertRedirect('/leads/'.$lead->uuid.'/edit')
            ->assertSessionHasErrors(['follow_up_date' => 'Choose today or a later date.']);
    });

    it('refuses a past inspection date on a status change while pending', function (): void {
        $lead = Lead::factory()->create(['status' => 'contacted', 'region' => 'houston', 'state' => 'TX']);

        $this->actingAs($this->admin)
            ->postJson('/leads/'.$lead->uuid.'/status', [
                'status' => 'contacted',
                'inspection_date' => '2026-12-01',
                'inspection_status' => 'pending',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['inspection_date']);
    });

    it('accepts a past inspection date on a status change once it is completed', function (): void {
        $lead = Lead::factory()->create(['status' => 'contacted', 'region' => 'houston', 'state' => 'TX']);

        $this->actingAs($this->admin)
            ->postJson('/leads/'.$lead->uuid.'/status', [
                'status' => 'contacted',
                'inspection_date' => '2026-12-01',
                'inspection_status' => 'completed',
            ])
            ->assertOk();
    });
});

describe('an existing closure', function (): void {
    it('refuses to move to a day that is over', function (): void {
        $closure = AvailabilityException::factory()->create(['date' => '2026-12-24', 'is_available' => false]);

        $this->actingAs($this->admin)
            ->putJson("/availability-exceptions/{$closure->uuid}", [
                'date' => '2026-12-05',
                'is_available' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date' => 'Choose today or a later date.']);

        expect($closure->refresh()->date->toDateString())->toBe('2026-12-24');
    });

    it('shows the refusal under the date on the Inertia form', function (): void {
        $closure = AvailabilityException::factory()->create(['date' => '2026-12-24', 'is_available' => false]);

        $this->actingAs($this->admin)
            ->from("/availability/{$closure->uuid}/edit")
            ->put("/availability/{$closure->uuid}", ['date' => '2026-12-05', 'is_available' => false])
            ->assertRedirect("/availability/{$closure->uuid}/edit")
            ->assertSessionHasErrors(['date' => 'Choose today or a later date.']);
    });
});
