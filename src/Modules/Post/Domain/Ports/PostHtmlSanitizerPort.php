<?php

declare(strict_types=1);

namespace Modules\Post\Domain\Ports;

interface PostHtmlSanitizerPort
{
    public function sanitize(string $html): string;
}
