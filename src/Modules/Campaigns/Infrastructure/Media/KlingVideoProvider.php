<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Media;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Campaigns\Application\Ports\VideoGenerationPort;
use Modules\Campaigns\Domain\Exceptions\VideoGenerationException;
use Modules\Campaigns\Domain\Models\SceneVideoRequest;
use Modules\Campaigns\Domain\Models\SceneVideoTask;
use Modules\Campaigns\Infrastructure\Queue\PollSceneVideoJob;
use Shared\Domain\Ports\StoragePort;

/**
 * Kling image-to-video adapter.
 *
 * The provider is asynchronous: `submit()` creates a task, `status()` is
 * polled by {@see PollSceneVideoJob},
 * and `download()` streams the finished clip into private storage. The
 * `external_task_id` is our idempotency key, so a retried HTTP call cannot
 * create a second billed generation.
 *
 * Request shape follows the current official docs:
 * POST {base}/image-to-video/{model}
 * `contents[]` = prompt + first_frame, `settings` = resolution/duration.
 */
final readonly class KlingVideoProvider implements VideoGenerationPort
{
    public function __construct(private StoragePort $storage) {}

    public function submit(SceneVideoRequest $request): SceneVideoTask
    {
        $config = $this->config();

        if ($config['api_key'] === '') {
            throw VideoGenerationException::notConfigured();
        }

        $payload = [
            'contents' => [
                ['type' => 'prompt', 'text' => $request->prompt],
                ['type' => 'first_frame', 'url' => $request->imageUrl],
            ],
            'settings' => [
                'resolution' => $request->resolution,
                'duration' => $request->durationSeconds,
                'audio' => 'off',
                'multi_shot' => false,
            ],
            'options' => [
                'external_task_id' => $request->idempotencyKey,
                'watermark_info' => ['enabled' => false],
            ],
        ];

        $response = Http::withToken($config['api_key'])
            ->acceptJson()
            ->asJson()
            ->timeout($config['timeout'])
            ->retry(2, 500, throw: false)
            ->post($config['base_url'].'/image-to-video/'.rawurlencode($config['model']), $payload);

        if ($response->failed()) {
            Log::warning('campaigns.video.submit_failed', [
                'status' => $response->status(),
                'scene' => $request->sceneUuid,
            ]);

            throw VideoGenerationException::provider('submit', $response->status());
        }

        $data = $response->json('data');

        if (! is_array($data) || ! isset($data['task_id'])) {
            throw VideoGenerationException::provider('submit');
        }

        return new SceneVideoTask(
            providerTaskId: (string) $data['task_id'],
            status: $this->normaliseStatus((string) ($data['task_status'] ?? 'submitted')),
        );
    }

    public function status(string $providerTaskId): SceneVideoTask
    {
        $config = $this->config();

        if ($config['api_key'] === '') {
            throw VideoGenerationException::notConfigured();
        }

        $path = str_replace('{task_id}', rawurlencode($providerTaskId), $config['status_path']);

        $response = Http::withToken($config['api_key'])
            ->acceptJson()
            ->timeout($config['timeout'])
            ->retry(2, 500, throw: false)
            ->get($config['base_url'].$path);

        if ($response->failed()) {
            throw VideoGenerationException::provider('status', $response->status());
        }

        $data = $response->json('data');

        if (! is_array($data)) {
            throw VideoGenerationException::provider('status');
        }

        $status = $this->normaliseStatus((string) ($data['task_status'] ?? 'processing'));
        $output = $data['task_result']['videos'][0]['url'] ?? null;

        return new SceneVideoTask(
            providerTaskId: $providerTaskId,
            status: $status,
            progress: $status === 'succeeded' ? 100 : 50,
            outputUrl: is_string($output) && $output !== '' ? $output : null,
            error: $status === 'failed' ? (string) ($data['task_status_msg'] ?? 'The provider failed the task.') : null,
        );
    }

    public function download(string $remoteUrl, string $path): array
    {
        $response = Http::timeout(180)->get($remoteUrl);

        if ($response->failed() || $response->body() === '') {
            throw VideoGenerationException::provider('download', $response->status());
        }

        $temporary = tempnam(sys_get_temp_dir(), 'kling_');

        if ($temporary === false) {
            throw VideoGenerationException::provider('download');
        }

        try {
            file_put_contents($temporary, $response->body());

            $stored = $this->storage->putFromPath($path, $temporary, 'private');

            return [
                'path' => $stored,
                'mime' => $response->header('Content-Type') ?: 'video/mp4',
                'bytes' => (int) ($response->header('Content-Length') ?: strlen($response->body())),
            ];
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    /**
     * @return array{api_key: string, base_url: string, model: string, status_path: string, timeout: int}
     */
    private function config(): array
    {
        return [
            'api_key' => trim((string) config('services.kling.api_key', '')),
            'base_url' => rtrim((string) config('services.kling.base_url', 'https://api-singapore.klingai.com'), '/'),
            'model' => (string) config('services.kling.model', 'kling-3.0'),
            'status_path' => (string) config('services.kling.status_path', '/tasks/{task_id}'),
            'timeout' => max(10, (int) config('services.kling.timeout', 60)),
        ];
    }

    private function normaliseStatus(string $status): string
    {
        return match (strtolower($status)) {
            'succeed', 'succeeded', 'success' => 'succeeded',
            'failed', 'fail' => 'failed',
            'processing', 'running' => 'processing',
            default => 'pending',
        };
    }
}
