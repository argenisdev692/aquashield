<?php

declare(strict_types=1);

namespace Modules\Post\Application\Ports;

use SplFileInfo;

interface PostCoverImageManagerPort
{
    public function storeUpload(string $postUuid, SplFileInfo $file): string;

    public function delete(string $path): void;

    public function assertManagedPath(string $path): void;

    public function publicUrl(string $path): string;
}
