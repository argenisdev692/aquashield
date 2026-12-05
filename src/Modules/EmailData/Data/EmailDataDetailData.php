<?php

declare(strict_types=1);

namespace Modules\EmailData\Data;

use Modules\EmailData\Models\EmailData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `emailRecord` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class EmailDataDetailData extends Data
{
    public function __construct(public EmailDataData $data) {}

    public static function fromModel(EmailData $emailData): self
    {
        return new self(EmailDataData::fromModel($emailData));
    }
}
