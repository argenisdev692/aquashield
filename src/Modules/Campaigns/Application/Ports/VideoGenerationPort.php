<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

use Modules\Campaigns\Domain\Models\SceneVideoRequest;
use Modules\Campaigns\Domain\Models\SceneVideoTask;

interface VideoGenerationPort
{
    public function submit(SceneVideoRequest $request): SceneVideoTask;

    public function status(string $providerTaskId): SceneVideoTask;

    /**
     * Download a provider-hosted clip into private storage.
     *
     * @return array{path: string, mime: string, bytes: int}
     */
    public function download(string $remoteUrl, string $path): array;
}
