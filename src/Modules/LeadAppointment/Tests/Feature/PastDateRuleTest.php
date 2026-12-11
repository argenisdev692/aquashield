<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\LeadAppointment\Domain\Exceptions\PastDateException;
use Modules\LeadAppointment\Infrastructure\Persistence\Eloquent\Models\AvailabilityException;
use Modules\LeadAppointment\Infrastructure\Persistence\Eloquent\Models\Lead;
use Modules\LeadAppointment\Tests\Support\LeadAppointmentFixtures;

uses(RefreshDatabase::class);

/*
 * A closure or a lead date may not be set in the past, but a record that already
 * holds a past date stays editable: only a CHANGED date is held to the rule.
 * "Today" is the office's calendar day (Chicago), never the UTC one.
 */

beforeEach(function (): void {
    LeadAppointmentFixtures::seedPermissions();
    $this->admin = LeadAppointmentFixtures::superAdmin();
    $this->today = CarbonImmutable::now('America/Chicago');
    $this->message = 'Choose today or a later date.';
});

function pastDateRuleLead(array $dates): array
{
    return [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@example.com',
        'region' => 'houston',
        ...$dates,
    ];
}

describe('availability closures', function (): void {
    it('refuses a new closure on a past day, and accepts today', function (): void {
        $this->actingAs($this->admin)
            ->postJson('/availability-exceptions', [
                'date' => $this->today->subDay()->toDateString(),
                'is_available' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date' => $this->message]);

        $this->actingAs($this->admin)
            ->postJson('/availability-exceptions', [
                'date' => $this->today->toDateString(),
                'is_available' => false,
            ])
            ->assertCreated();
    });

    it('lets an old closure keep its date while its reason changes', function (): void {
        $old = AvailabilityException::factory()->create([
            'date' => $this->today->subDays(20)->toDateString(),
            'is_available' => false,
            'reason' => 'Storm',
        ]);

        $this->actingAs($this->admin)
            ->putJson("/availability-exceptions/{$old->uuid}", [
                'date' => $this->today->subDays(20)->toDateString(),
                'is_available' => false,
                'reason' => 'Storm, office closed',
            ])
            ->assertOk();

        expect($old->refresh()->reason)->toBe('Storm, office closed');
    });

    it('refuses moving a closure onto a different past day', function (): void {
        $old = AvailabilityException::factory()->create([
            'date' => $this->today->subDays(20)->toDateString(),
            'is_available' => false,
        ]);

        $this->actingAs($this->admin)
            ->putJson("/availability-exceptions/{$old->uuid}", [
                'date' => $this->today->subDays(10)->toDateString(),
                'is_available' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date' => $this->message]);
    });

    it('refuses a bulk range that starts in the past', function (): void {
        $this->actingAs($this->admin)
            ->postJson('/availability-exceptions/bulk-range', [
                'from' => $this->today->subDay()->toDateString(),
                'to' => $this->today->addDays(2)->toDateString(),
                'is_available' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from' => $this->message]);

        expect(AvailabilityException::query()->count())->toBe(0);
    });
});

describe('lead dates', function (): void {
    it('refuses a past follow-up or inspection date on a new lead', function (): void {
        $this->actingAs($this->admin)
            ->postJson('/leads', pastDateRuleLead([
                'follow_up_date' => $this->today->subDay()->toDateString(),
                'inspection_date' => $this->today->subDays(3)->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'follow_up_date' => $this->message,
                'inspection_date' => PastDateException::INSPECTION,
            ]);

        $this->actingAs($this->admin)
            ->postJson('/leads', pastDateRuleLead(['follow_up_date' => $this->today->toDateString()]))
            ->assertCreated();
    });

    it('saves an old lead that keeps the past dates it already holds', function (): void {
        $past = $this->today->subDays(30)->toDateString();
        $lead = Lead::factory()->create([
            'region' => 'houston',
            'state' => 'TX',
            'follow_up_date' => $past,
            'inspection_date' => $past,
        ]);

        $this->actingAs($this->admin)
            ->putJson('/leads/'.$lead->uuid, pastDateRuleLead([
                'follow_up_date' => $past,
                'inspection_date' => $past,
                'notes' => 'Called again',
            ]))
            ->assertOk();

        expect($lead->refresh()->notes)->toBe('Called again');
    });

    it('refuses changing a lead date to another past day, and accepts a future one', function (): void {
        $past = $this->today->subDays(30)->toDateString();
        $lead = Lead::factory()->create([
            'region' => 'houston',
            'state' => 'TX',
            'follow_up_date' => $past,
        ]);

        $this->actingAs($this->admin)
            ->putJson('/leads/'.$lead->uuid, pastDateRuleLead([
                'follow_up_date' => $this->today->subDays(2)->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['follow_up_date' => $this->message]);

        $this->actingAs($this->admin)
            ->putJson('/leads/'.$lead->uuid, pastDateRuleLead([
                'follow_up_date' => $this->today->addDays(2)->toDateString(),
            ]))
            ->assertOk();
    });

    it('applies the same rule when the status change carries an inspection date', function (): void {
        $past = $this->today->subDays(30)->toDateString();
        $lead = Lead::factory()->create([
            'status' => 'contacted',
            'region' => 'houston',
            'state' => 'TX',
            'inspection_date' => $past,
        ]);

        $this->actingAs($this->admin)
            ->postJson('/leads/'.$lead->uuid.'/status', [
                'status' => 'contacted',
                'inspection_date' => $this->today->subDays(2)->toDateString(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['inspection_date' => PastDateException::INSPECTION]);

        $this->actingAs($this->admin)
            ->postJson('/leads/'.$lead->uuid.'/status', [
                'status' => 'contacted',
                'inspection_date' => $past,
            ])
            ->assertOk();
    });
});
