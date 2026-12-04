<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Http\Controllers\Api;

use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\ContactSupport\Data\ContactSupportReceiptData;
use Modules\ContactSupport\Data\HoneypotData;
use Modules\ContactSupport\Http\Requests\StoreContactSupportRequest;
use Modules\ContactSupport\Jobs\NotifyOfficeOfContactMessageJob;
use Modules\ContactSupport\Models\ContactSupport;
use Spatie\Honeypot\Honeypot;
use Spatie\Honeypot\SpamProtection;

/**
 * Public contact form intake. Unauthenticated by design. Three abuse controls:
 * the per-IP route throttle, the honeypot challenge and the silent drop.
 *
 * A filled or tampered trap is spam and gets the SAME 201 response as success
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
     * Accept a public contact message.
     *
     * Fetch the challenge when the form loads, not when it is submitted: a post
     * made within about one second of issuing it is treated as spam. A request
     * without the hidden fields gets 422; a filled, early or tampered trap gets
     * the same 201 receipt as success without creating a record.
     */
    #[BodyParameter('my_name', description: 'Hidden trap field. Use `name_field_name` from the challenge as the key and leave it empty.', required: true, type: 'string')]
    #[BodyParameter('valid_from', description: 'The `encrypted_valid_from` value from the challenge.', required: true, type: 'string')]
    #[Response(404, description: 'The contact intake is switched off.', type: 'array{message: string}')]
    public function store(StoreContactSupportRequest $request): JsonResponse
    {
        if ($request->isSpam($this->spamProtection, $this->honeypot)) {
            // No request data in the context: it is guest PII. The count is
            // what tells an operator that real messages are being dropped.
            Log::info('contact_support.submission_dropped');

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

        NotifyOfficeOfContactMessageJob::dispatch($contactSupport->uuid);

        return $this->receipt($contactSupport->uuid);
    }

    /**
     * Issue the hidden anti-spam fields.
     *
     * Call this when the form loads and send `name_field_name` (empty) plus
     * `valid_from_field_name` (the `encrypted_valid_from` value) with the
     * message.
     */
    #[Response(404, description: 'The contact intake is switched off.', type: 'array{message: string}')]
    public function honeypot(): HoneypotData
    {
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
}
