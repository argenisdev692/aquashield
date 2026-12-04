<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RouteInstance;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\ContactSupport\Http\Requests\StoreContactSupportRequest;
use Modules\ContactSupport\Models\ContactSupport;
use Spatie\Activitylog\Models\Activity;
use Spatie\Honeypot\EncryptedTime;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['contact-support.enabled' => true]);
});

/** @return array<string, mixed> */
function contactSupportBasePayload(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'email' => 'ADA@AQUASHIELDRESTORATIONUSA.COM',
        'phone' => '(713) 555-0199',
        'subject' => 'Water damage question',
        'message' => 'I need an estimate for a ceiling leak.',
        'sms_consent' => true,
    ], $overrides);
}

function contactSupportTrapField(): string
{
    $name = (string) config('honeypot.name_field_name');

    return config('honeypot.randomize_name_field_name')
        ? $name.'_'.Str::random(12)
        : $name;
}

/** @return array<string, string> */
function contactSupportHoneypotFields(): array
{
    return [
        contactSupportTrapField() => '',
        (string) config('honeypot.valid_from_field_name') => (string) EncryptedTime::create(now()->subMinute()),
    ];
}

/** @return array<string, mixed> */
function contactSupportPayload(array $overrides = []): array
{
    return array_merge(
        contactSupportBasePayload(),
        contactSupportHoneypotFields(),
        $overrides,
    );
}

it('serves a honeypot challenge for the public form', function (): void {
    $baseName = (string) config('honeypot.name_field_name');

    $response = $this->getJson('/api/contact-supports/honeypot')
        ->assertOk()
        ->assertJsonStructure([
            'enabled',
            'name_field_name',
            'unrandomized_name_field_name',
            'valid_from_field_name',
            'encrypted_valid_from',
            'with_csp',
        ])
        ->assertJsonPath('enabled', true)
        ->assertJsonPath('unrandomized_name_field_name', $baseName)
        ->assertJsonPath('valid_from_field_name', (string) config('honeypot.valid_from_field_name'));

    expect($response->json('name_field_name'))->toStartWith($baseName)
        ->and($response->json('encrypted_valid_from'))->toBeString()->not->toBeEmpty();
});

it('rejects a submission without the honeypot challenge', function (): void {
    $this->postJson('/api/contact-supports', contactSupportBasePayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('honeypot');

    expect(ContactSupport::query()->count())->toBe(0);
});

it('accepts a valid public contact message without authentication', function (): void {
    $response = $this->postJson('/api/contact-supports', contactSupportPayload())
        ->assertCreated()
        ->assertJsonPath('status', 'received')
        ->assertJsonStructure(['reference', 'status'])
        ->assertJsonMissingPath('first_name')
        ->assertJsonMissingPath('email')
        ->assertJsonMissingPath('phone')
        ->assertJsonMissingPath('message');

    $record = ContactSupport::query()
        ->where('uuid', $response->json('reference'))
        ->firstOrFail();

    expect($record->first_name)->toBe('Ada')
        ->and($record->last_name)->toBe('Lovelace')
        ->and($record->email)->toBe('ada@aquashieldrestorationusa.com')
        ->and($record->phone)->toBe('+17135550199')
        ->and($record->subject)->toBe('Water damage question')
        ->and($record->message)->toBe('I need an estimate for a ceiling leak.')
        ->and($record->sms_consent)->toBeTrue()
        ->and($record->readed)->toBeFalse()
        ->and($record->is_spam)->toBeFalse()
        ->and($record->spam_score)->toBe(0)
        ->and($record->spam_reasons)->toBeNull();
});

it('rejects an invalid contact message with 422', function (): void {
    $this->postJson('/api/contact-supports', [
        'email' => 'not-an-email',
        'phone' => 'abc',
        'subject' => str_repeat('s', 151),
        'message' => str_repeat('m', 5001),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['first_name', 'last_name', 'email', 'phone', 'subject', 'message']);
});

it('defaults sms_consent to false when it is omitted', function (): void {
    $payload = contactSupportPayload();
    unset($payload['sms_consent']);

    $response = $this->postJson('/api/contact-supports', $payload)->assertCreated();

    $record = ContactSupport::query()
        ->where('uuid', $response->json('reference'))
        ->firstOrFail();

    expect($record->sms_consent)->toBeFalse();
});

it('ignores client-supplied identifiers and triage flags', function (): void {
    $forgedUuid = (string) Str::uuid7();

    $response = $this->postJson('/api/contact-supports', contactSupportPayload([
        'uuid' => $forgedUuid,
        'readed' => true,
        'is_spam' => true,
        'spam_score' => 99,
        'spam_reasons' => ['forged'],
        'deleted_at' => now()->toIso8601String(),
    ]))->assertCreated();

    $record = ContactSupport::query()
        ->where('uuid', $response->json('reference'))
        ->firstOrFail();

    expect($record->uuid)->not->toBe($forgedUuid)
        ->and($record->readed)->toBeFalse()
        ->and($record->is_spam)->toBeFalse()
        ->and($record->spam_score)->toBe(0)
        ->and($record->spam_reasons)->toBeNull()
        ->and($record->deleted_at)->toBeNull();
});

it('silently drops a submission whose honeypot field is filled', function (): void {
    config([
        'honeypot.randomize_name_field_name' => false,
        'honeypot.name_field_name' => 'website',
    ]);

    $this->postJson('/api/contact-supports', contactSupportPayload([
        'website' => 'filled by a bot',
    ]))->assertCreated()
        ->assertJsonPath('status', 'received');

    expect(ContactSupport::query()->count())->toBe(0);
});

it('silently drops a submission with a future honeypot timestamp', function (): void {
    $this->postJson('/api/contact-supports', contactSupportPayload([
        (string) config('honeypot.valid_from_field_name') => (string) EncryptedTime::create(now()->addMinute()),
    ]))->assertCreated();

    expect(ContactSupport::query()->count())->toBe(0);
});

it('silently drops a submission with a tampered honeypot timestamp', function (): void {
    $this->postJson('/api/contact-supports', contactSupportPayload([
        (string) config('honeypot.valid_from_field_name') => 'not-a-valid-timestamp',
    ]))->assertCreated();

    expect(ContactSupport::query()->count())->toBe(0);
});

it('throttles the public endpoint per IP', function (): void {
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->postJson('/api/contact-supports', contactSupportPayload([
            'email' => "ada{$attempt}@aquashieldrestorationusa.com",
        ]))->assertCreated();
    }

    $this->postJson('/api/contact-supports', contactSupportPayload([
        'email' => 'ada-over-limit@aquashieldrestorationusa.com',
    ]))->assertTooManyRequests();
});

it('keeps the minute and day limits on separate keys', function (): void {
    $limiter = RateLimiter::limiter('contact-supports');

    expect($limiter)->toBeInstanceOf(Closure::class);

    $limits = $limiter(Request::create('/api/contact-supports', 'POST'));

    expect($limits)->toHaveCount(2)
        ->and($limits[0]->maxAttempts)->toBe(5)
        ->and($limits[1]->maxAttempts)->toBe(100)
        ->and($limits[0]->key)->not->toBe($limits[1]->key);
});

it('throttles the honeypot challenge per IP', function (): void {
    // Thirty requests can outlast the one-minute window on a slow database.
    $this->freezeTime();

    for ($attempt = 1; $attempt <= 30; $attempt++) {
        $this->getJson('/api/contact-supports/honeypot')->assertOk();
    }

    $this->getJson('/api/contact-supports/honeypot')->assertTooManyRequests();
});

it('exposes the intake without authentication by design', function (): void {
    $store = Route::getRoutes()->getByName('api.contact-supports.store');
    $challenge = Route::getRoutes()->getByName('api.contact-supports.honeypot');

    expect($store)->toBeInstanceOf(RouteInstance::class)
        ->and($challenge)->toBeInstanceOf(RouteInstance::class)
        ->and($store->gatherMiddleware())->not->toContain('auth')
        ->and($challenge->gatherMiddleware())->not->toContain('auth')
        ->and((new StoreContactSupportRequest)->authorize())->toBeTrue();
});

it('rejects a non-scalar honeypot field instead of silently dropping the message', function (): void {
    $this->post('/api/contact-supports', contactSupportPayload([
        'my_name_extra' => UploadedFile::fake()->create('cv.pdf', 10),
    ]))->assertUnprocessable()->assertJsonValidationErrors('honeypot');

    expect(ContactSupport::query()->count())->toBe(0);
});

it('records consent evidence server-side and ignores a forged version', function (): void {
    $response = $this->withHeader('User-Agent', str_repeat('a', 600))
        ->postJson('/api/contact-supports', contactSupportPayload([
            'consent_text_version' => 'forged-version',
        ]))->assertCreated();

    $record = ContactSupport::query()
        ->where('uuid', $response->json('reference'))
        ->firstOrFail();

    expect($record->sms_consent)->toBeTrue()
        ->and($record->sms_consent_at)->not->toBeNull()
        ->and($record->sms_consent_ip)->toBe('127.0.0.1')
        ->and(mb_strlen((string) $record->sms_consent_user_agent))->toBe(500)
        ->and($record->sms_consent_source)->toBe('website')
        ->and($record->consent_text_version)->toBe((string) config('contact-support.sms_consent_version'))
        ->and($record->consent_text_version)->not->toBe('forged-version');
});

it('leaves consent evidence null when consent is declined', function (): void {
    $response = $this->postJson('/api/contact-supports', contactSupportPayload([
        'sms_consent' => false,
    ]))->assertCreated();

    $record = ContactSupport::query()
        ->where('uuid', $response->json('reference'))
        ->firstOrFail();

    expect($record->sms_consent)->toBeFalse()
        ->and($record->sms_consent_at)->toBeNull()
        ->and($record->sms_consent_ip)->toBeNull()
        ->and($record->consent_text_version)->toBeNull();
});

it('returns 404 on both routes when the intake is disabled', function (): void {
    config(['contact-support.enabled' => false]);

    $this->getJson('/api/contact-supports/honeypot')->assertNotFound();
    $this->postJson('/api/contact-supports', contactSupportPayload())->assertNotFound();
    $this->postJson('/api/contact-supports', [])->assertNotFound();

    expect(ContactSupport::query()->count())->toBe(0);
});

it('keeps the configured consent version within its column', function (): void {
    // SQLite ignores varchar lengths, so the 64-character limit is asserted here.
    expect(mb_strlen((string) config('contact-support.sms_consent_version')))->toBeLessThanOrEqual(64);
});

/**
 * The payload a real form sends: the challenge exactly as it was issued.
 *
 * @param array<string, mixed> $challenge
 * @return array<string, mixed>
 */
function contactSupportIssuedPayload(array $challenge): array
{
    return array_merge(contactSupportBasePayload(), [
        $challenge['name_field_name'] => '',
        $challenge['valid_from_field_name'] => $challenge['encrypted_valid_from'],
    ]);
}

it('accepts the issued challenge once the minimum delay has passed', function (): void {
    $challenge = $this->getJson('/api/contact-supports/honeypot')->json();

    $this->travel(2)->seconds();

    $this->postJson('/api/contact-supports', contactSupportIssuedPayload($challenge))->assertCreated();

    expect(ContactSupport::query()->count())->toBe(1);
});

it('drops a challenge posted at once and logs the drop without personal data', function (): void {
    $this->freezeTime();
    Log::spy();

    $challenge = $this->getJson('/api/contact-supports/honeypot')->json();

    $this->postJson('/api/contact-supports', contactSupportIssuedPayload($challenge))->assertCreated();

    expect(ContactSupport::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->once()->with('contact_support.submission_dropped');
});

it('drops an unreadable timestamp ciphertext instead of failing', function (string $validFrom): void {
    $this->postJson('/api/contact-supports', contactSupportPayload([
        (string) config('honeypot.valid_from_field_name') => $validFrom,
    ]))->assertCreated();

    expect(ContactSupport::query()->count())->toBe(0);
})->with([
    'not serialized' => fn (): string => Crypt::encryptString('not-a-timestamp'),
    'serialized array' => fn (): string => Crypt::encrypt(['not-a-timestamp']),
]);

it('rejects a phone number without enough digits', function (string $phone): void {
    $this->postJson('/api/contact-supports', contactSupportPayload(['phone' => $phone]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');

    expect(ContactSupport::query()->count())->toBe(0);
})->with(['((((((((((', '--- --- ---', '(1) 2-3 4-5-6']);

it('keeps guest personal data out of the activity log', function (): void {
    $reference = $this->postJson('/api/contact-supports', contactSupportPayload())
        ->assertCreated()
        ->json('reference');

    ContactSupport::query()->where('uuid', $reference)->firstOrFail()
        ->forceFill(['readed' => true])
        ->save();

    $entries = Activity::query()->where('log_name', 'contact_support')->get();

    expect($entries)->not->toBeEmpty()
        ->and($entries->toJson())
        ->not->toContain('Lovelace')
        ->not->toContain('aquashieldrestorationusa')
        ->not->toContain('7135550199')
        ->not->toContain('ceiling leak')
        ->not->toContain('127.0.0.1');
});
