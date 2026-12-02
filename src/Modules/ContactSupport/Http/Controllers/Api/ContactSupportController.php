<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\ContactSupport\Data\ContactSupportReceiptData;
use Modules\ContactSupport\Data\HoneypotData;
use Modules\ContactSupport\Http\Requests\StoreContactSupportRequest;
use Modules\ContactSupport\Models\ContactSupport;
use Spatie\Honeypot\Exceptions\SpamException;
use Spatie\Honeypot\Honeypot;
use Spatie\Honeypot\SpamProtection;

/**
 * Public contact form intake. Unauthenticated by design. Three abuse controls:
 * the per-IP route throttle, the honeypot challenge and the silent drop.
 *
 * A real form calls `honeypot()` first and echoes the hidden trap field and
 * encrypted timestamp back. A submission without them is a client error (422);
 * a filled or tampered trap is spam and gets the SAME 201 response as success
 * with nothing written, so a bot cannot learn it was caught.
 *
 * Scramble documents the request from StoreContactSupportRequest and the
 * responses from ContactSupportReceiptData / HoneypotData.
 */
final readonly class ContactSupportController
{
    public function __construct(
        private SpamProtection $spamProtection,
        private Honeypot $honeypot,
    ) {}

    /**
     * Accept a public contact message. Fetch the challenge first: a request
     * without the hidden fields gets 422; a filled or tampered trap gets the
     * same 201 receipt as success without creating a record.
     */
    public function store(StoreContactSupportRequest $request): JsonResponse
    {
        $this->ensureEnabled();

        $payload = $request->all();

        if ($this->hasStructuredHoneypotField($payload)) {
            throw ValidationException::withMessages([
                'honeypot' => 'The form verification is invalid. Request a new challenge and try again.',
            ]);
        }

        if ($this->missingHoneypotFields($payload)) {
            throw ValidationException::withMessages([
                'honeypot' => 'The form verification is missing or invalid. Request a new challenge and try again.',
            ]);
        }

        try {
            $this->spamProtection->check($this->honeypotPayload($payload));
        } catch (SpamException) {
            return $this->receipt((string) Str::uuid7());
        }

        $contactSupport = new ContactSupport($request->validated());

        if ($contactSupport->sms_consent) {
            $contactSupport->forceFill([
                'sms_consent_at' => now(),
                'sms_consent_ip' => $request->ip(),
                'sms_consent_user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                'sms_consent_source' => 'website',
                'consent_text_version' => (string) config('contact-support.sms_consent_version'),
            ]);
        }

        $contactSupport->save();

        return $this->receipt($contactSupport->uuid);
    }

    /**
     * Issue the hidden anti-spam fields. Call this before POSTing the contact
     * form and send `name_field_name` (empty) plus `valid_from_field_name`
     * (the `encrypted_valid_from` value) with the message.
     */
    public function honeypot(): HoneypotData
    {
        $this->ensureEnabled();

        $fields = $this->honeypot->toArray();

        return new HoneypotData(
            enabled: (bool) $fields['enabled'],
            nameFieldName: (string) $fields['nameFieldName'],
            unrandomizedNameFieldName: (string) $fields['unrandomizedNameFieldName'],
            validFromFieldName: (string) $fields['validFromFieldName'],
            encryptedValidFrom: (string) $fields['encryptedValidFrom'],
            withCsp: (bool) $fields['withCsp'],
        );
    }

    private function receipt(string $reference): JsonResponse
    {
        return response()->json(new ContactSupportReceiptData($reference), 201);
    }

    /**
     * A real form always carries the random trap input and the encrypted
     * timestamp. Missing fields are a client error, not spam: fail loudly so a
     * legitimate integrator does not silently lose a message.
     *
     * @param array<string, mixed> $payload
     */
    private function missingHoneypotFields(array $payload): bool
    {
        if (! config('honeypot.enabled')) {
            return false;
        }

        $trapPrefix = $this->honeypot->unrandomizedNameFieldName();
        $hasTrapField = false;

        foreach (array_keys($payload) as $key) {
            if (str_starts_with((string) $key, $trapPrefix)) {
                $hasTrapField = true;

                break;
            }
        }

        if (! $hasTrapField) {
            return true;
        }

        if (! config('honeypot.valid_from_timestamp')) {
            return false;
        }

        return ! array_key_exists($this->honeypot->validFromFieldName(), $payload);
    }

    private function ensureEnabled(): void
    {
        abort_unless((bool) config('contact-support.enabled'), 404);
    }

    /**
     * `spatie/laravel-honeypot` only reads the trap field and the encrypted
     * timestamp. Handing it the whole request lets any other field influence
     * the verdict, so it gets exactly the fields it inspects.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function honeypotPayload(array $payload): array
    {
        $trapPrefix = $this->honeypot->unrandomizedNameFieldName();
        $validFrom = $this->honeypot->validFromFieldName();

        $fields = [];

        foreach ($payload as $key => $value) {
            $key = (string) $key;

            if ($key === $validFrom || str_starts_with($key, $trapPrefix)) {
                $fields[$key] = $value;
            }
        }

        return $fields;
    }

    /**
     * The honeypot package takes the first key that starts with the trap prefix
     * and treats any non-empty value as spam. An uploaded file or a nested
     * array under such a key would therefore be read as a filled trap and the
     * submission silently dropped. Only the fields the package inspects are
     * required to be scalar; every other unknown field stays ignored, which is
     * the documented contract for forged delivery metadata.
     *
     * @param array<string, mixed> $payload
     */
    private function hasStructuredHoneypotField(array $payload): bool
    {
        $trapPrefix = $this->honeypot->unrandomizedNameFieldName();
        $validFrom = $this->honeypot->validFromFieldName();

        foreach ($payload as $key => $value) {
            $key = (string) $key;

            if ($key !== $validFrom && ! str_starts_with($key, $trapPrefix)) {
                continue;
            }

            if (! is_scalar($value) && $value !== null) {
                return true;
            }
        }

        return false;
    }
}
