<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Http\Requests;

final class UpdateEsxFileRequest extends EsxFileRequest
{
    protected function creating(): bool
    {
        return false;
    }
}
