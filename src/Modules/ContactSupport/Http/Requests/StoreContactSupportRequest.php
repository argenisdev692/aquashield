<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Public contact form. Delivery metadata (uuid, readed, is_spam, spam_score,
 * spam_reasons) is never accepted from the client; the model's fillable
 * allowlist is the second line of defence. The honeypot fields are
 * intentionally absent from `rules()`: SpamProtection reads the whole request
 * and a submitted trap must stay out of `validated()`.
 */
final class StoreContactSupportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Public intake: there is no actor. Abuse is bounded by the route
        // throttle and the honeypot check in the controller.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }

        $phone = $this->input('phone');

        if (is_string($phone) && trim($phone) !== '') {
            $this->merge(['phone' => $this->normalizePhone($phone)]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9\s().-]{7,20}$/'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
            'sms_consent' => ['sometimes', 'boolean'],
        ];
    }

    private function normalizePhone(string $raw): string
    {
        $trimmed = trim($raw);
        $digits = (string) preg_replace('/\D+/', '', $trimmed);

        if (strlen($digits) === 10) {
            return '+1'.$digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return '+'.$digits;
        }

        return $trimmed;
    }
}
