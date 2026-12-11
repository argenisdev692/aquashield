<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Http\Requests;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Modules\TaxDocuments\Models\W9Form;
use Shared\Domain\Enums\Permission;

/** A form signed on paper and scanned. */
final class UploadSignedW9Request extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateTaxDocument->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $isPdf = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile || file_get_contents((string) $value->getRealPath(), length: 5) !== '%PDF-') {
                $fail('The :attribute must be a PDF.');
            }
        };

        return [
            'file' => ['required', 'file', 'extensions:pdf', 'mimetypes:application/pdf', 'max:10240', $isPdf],
            'signed_by_name' => ['required', 'string', 'max:255'],
            'signed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now(W9Form::timezone())->toDateString()],
        ];
    }
}
