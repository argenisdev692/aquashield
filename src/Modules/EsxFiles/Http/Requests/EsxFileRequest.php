<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\EsxFiles\Support\EsxDocumentFile;
use Modules\EsxFiles\Support\EsxFileName;
use Shared\Domain\Enums\Permission;

/**
 * The create and update requests share one write contract. A subclass only says
 * which one it is: the OpenAPI generator reads the rules without a route.
 */
abstract class EsxFileRequest extends FormRequest
{
    /**
     * 100 MB: the PHP `upload_max_filesize` and the web server limit must allow
     * it too, or the upload fails before this rule runs.
     */
    public const int MAX_FILE_KILOBYTES = 102_400;

    abstract protected function creating(): bool;

    /**
     * Whether the user may write at all. Whose file it is is decided by the save
     * action, because a permission cannot say "only your own".
     */
    public function authorize(): bool
    {
        $permission = $this->creating() ? Permission::CreateEsxFile : Permission::UpdateEsxFile;

        return $this->user()?->can($permission->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'file_name' => ['sometimes', 'required', 'string', 'max:'.EsxFileName::MAX_LENGTH, 'not_regex:'.EsxFileName::FORBIDDEN],
            'file' => [
                $this->creating() ? 'required' : 'sometimes',
                'file',
                'extensions:esx',
                'max:'.self::MAX_FILE_KILOBYTES,
                new EsxDocumentFile,
            ],
        ];
    }

    /** @return array{file_name?: string} */
    public function fields(): array
    {
        /** @var array{file_name?: string} */
        return $this->safe()->only(['file_name']);
    }

    public function esxFile(): ?UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : null;
    }

    /** Collapses stray whitespace; a new upload without a name is named after its file. */
    protected function prepareForValidation(): void
    {
        $name = $this->input('file_name');

        if (is_string($name) && trim($name) !== '') {
            $this->merge(['file_name' => Str::squish($name)]);

            return;
        }

        $this->request->remove('file_name');

        $file = $this->esxFile();

        if ($this->creating() && $file !== null) {
            $this->merge(['file_name' => EsxFileName::fromUpload($file->getClientOriginalName())]);
        }
    }
}
