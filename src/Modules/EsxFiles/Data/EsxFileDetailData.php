<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Data;

use App\Models\User;
use Modules\EsxFiles\Models\EsxFile;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `file` prop of the show and edit screens, and the API detail body. */
#[MapOutputName(SnakeCaseMapper::class)]
final class EsxFileDetailData extends Data
{
    public function __construct(public EsxFileData $data) {}

    public static function fromModel(EsxFile $file, User $actor): self
    {
        return new self(EsxFileData::fromModel($file, $actor));
    }
}
