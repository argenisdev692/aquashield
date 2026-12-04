<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Http\Requests;

use Closure;
use ErrorException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Shared\Domain\Services\UsPhoneNormalizer;
use Spatie\Honeypot\Exceptions\SpamException;
use Spatie\Honeypot\Honeypot;
use Spatie\Honeypot\SpamProtection;
use TypeError;

/**
 * Public contact form. Delivery metadata (uuid, readed, is_spam, spam_score,
 * spam_reasons) is never accepted from the client. The form must also send the
 * honeypot fields issued by GET /contact-supports/honeypot.
 */
final class StoreContactSupportRequest extends FormRequest
{
    // The honeypot fields stay out of `rules()` so a submitted trap never
    // reaches `validated()` and the model. They are checked in `after()`.

    public function authorize(): bool
    {
        // Public intake: there is no actor. Abuse is bounded by the route
        // throttle and the honeypot.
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
            $this->merge(['phone' => UsPhoneNormalizer::normalize($phone)]);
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
            // At least seven digits. Ten-digit US numbers are stored as +1XXXXXXXXXX.
            'phone' => ['bail', 'required', 'string', 'max:20', 'regex:/^(?=(?:\D*\d){7})\+?[0-9\s().-]{7,20}$/'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:5000'],
            'sms_consent' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * A real form always carries the trap input and the encrypted timestamp.
     * Missing or structured fields are a client error, not spam: fail loudly so
     * a legitimate integrator does not silently lose a message.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(Honeypot $honeypot): array
    {
        return [
            function (Validator $validator) use ($honeypot): void {
                $fields = $this->honeypotFields($honeypot);

                // The package would read a file or array as a filled trap and
                // silently drop the message.
                if (array_any($fields, static fn (mixed $value): bool => $value !== null && ! is_scalar($value))) {
                    $validator->errors()->add('honeypot', 'The form verification is invalid. Request a new challenge and try again.');

                    return;
                }

                if ($this->isMissingHoneypotField($honeypot, $fields)) {
                    $validator->errors()->add('honeypot', 'The form verification is missing or invalid. Request a new challenge and try again.');
                }
            },
        ];
    }

    /** A filled trap, or a timestamp that is early, tampered or unreadable. */
    public function isSpam(SpamProtection $spamProtection, Honeypot $honeypot): bool
    {
        try {
            $spamProtection->check($this->honeypotFields($honeypot));
        } catch (SpamException|ErrorException|TypeError) {
            // The package lets a ciphertext this app issued for something else
            // escape as an unserialize warning or a type error. That is a
            // tampered trap, so it gets the same answer as one.
            return true;
        }

        return false;
    }

    /**
     * Only the fields the honeypot package inspects. Handing it the whole
     * request would let any other field influence the verdict.
     *
     * @return array<string, mixed>
     */
    private function honeypotFields(Honeypot $honeypot): array
    {
        $trapPrefix = $honeypot->unrandomizedNameFieldName();
        $validFrom = $honeypot->validFromFieldName();

        return array_filter(
            $this->all(),
            static fn (int|string $key): bool => (string) $key === $validFrom || str_starts_with((string) $key, $trapPrefix),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /** @param array<string, mixed> $fields */
    private function isMissingHoneypotField(Honeypot $honeypot, array $fields): bool
    {
        if (! config('honeypot.enabled')) {
            return false;
        }

        $trapPrefix = $honeypot->unrandomizedNameFieldName();

        if (! array_any(array_keys($fields), static fn (int|string $key): bool => str_starts_with((string) $key, $trapPrefix))) {
            return true;
        }

        return config('honeypot.valid_from_timestamp')
            && ! array_key_exists($honeypot->validFromFieldName(), $fields);
    }
}
