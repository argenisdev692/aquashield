<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Modules\CompanyData\Models\CompanyData;
use Modules\ContactSupport\Jobs\NotifyOfficeOfContactMessageJob;
use Modules\ContactSupport\Mail\NewContactMessageMail;
use Modules\ContactSupport\Models\ContactSupport;
use Spatie\Honeypot\EncryptedTime;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['contact-support.enabled' => true]);

    $company = new CompanyData;
    $company->fill([
        'name' => 'Victor Lara',
        'company_name' => 'AquaShield Restoration USA',
        'email' => 'office@aquashieldrestorationusa.com',
    ]);
    $company->user_id = User::factory()->create()->id;
    $company->save();
});

/** @return array<string, mixed> */
function notificationPayload(string $trapValue = ''): array
{
    return [
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ada@aquashieldrestorationusa.com',
        'phone' => '(713) 555-0199',
        'subject' => 'Ceiling leak',
        'message' => 'Water is coming through the ceiling.',
        (string) config('honeypot.name_field_name') => $trapValue,
        (string) config('honeypot.valid_from_field_name') => (string) EncryptedTime::create(now()->subSeconds(5)),
    ];
}

it('queues the office notification on the emails queue with only the uuid', function (): void {
    Queue::fake();

    $reference = $this->postJson('/api/contact-supports', notificationPayload())
        ->assertCreated()
        ->json('reference');

    Queue::assertPushedOn(
        NotifyOfficeOfContactMessageJob::QUEUE,
        NotifyOfficeOfContactMessageJob::class,
        fn (NotifyOfficeOfContactMessageJob $job): bool => $job->uuid === $reference
            && ! str_contains(serialize($job), 'Lovelace'),
    );
});

it('queues nothing for a dropped spam submission', function (): void {
    Queue::fake();

    $this->postJson('/api/contact-supports', notificationPayload('filled by a bot'))->assertCreated();

    Queue::assertNothingPushed();
});

it('emails the company data mailbox a link without the visitor data', function (): void {
    Mail::fake();

    $this->postJson('/api/contact-supports', notificationPayload())->assertCreated();
    $uuid = ContactSupport::query()->firstOrFail()->uuid;

    Mail::assertSent(NewContactMessageMail::class, function (NewContactMessageMail $mail) use ($uuid): bool {
        $html = $mail->render();

        return $mail->hasTo('office@aquashieldrestorationusa.com')
            && str_contains($html, '/contact-supports/'.$uuid)
            && ! str_contains($html, 'Lovelace')
            && ! str_contains($html, 'Water is coming')
            && ! str_contains($html, '555');
    });
});

it('sends nothing for a message deleted before the worker ran', function (): void {
    Mail::fake();
    Queue::fake();

    $this->postJson('/api/contact-supports', notificationPayload())->assertCreated();
    $message = ContactSupport::query()->firstOrFail();
    $message->delete();

    app()->call([new NotifyOfficeOfContactMessageJob($message->uuid), 'handle']);

    Mail::assertNothingSent();
});
