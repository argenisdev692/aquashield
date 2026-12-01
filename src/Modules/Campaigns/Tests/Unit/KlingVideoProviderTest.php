<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Modules\Campaigns\Domain\Exceptions\VideoGenerationException;
use Modules\Campaigns\Domain\Models\SceneVideoRequest;
use Modules\Campaigns\Infrastructure\Media\KlingVideoProvider;
use Shared\Domain\Ports\StoragePort;

function klingRequest(): SceneVideoRequest
{
    return new SceneVideoRequest(
        campaignUuid: 'campaign-uuid',
        sceneUuid: 'scene-uuid',
        prompt: 'Slow push-in on a roof inspection, storm clouds behind.',
        imageUrl: 'https://example.com/signed-image.jpg',
        idempotencyKey: 'idem-1',
        aspectRatio: '9:16',
        resolution: '1080p',
        durationSeconds: 5,
    );
}

it('submits an image-to-video task and maps the provider status', function (): void {
    config()->set('services.kling.api_key', 'test-key');
    config()->set('services.kling.base_url', 'https://kling.test');
    config()->set('services.kling.model', 'kling-3.0');

    Http::fake([
        'https://kling.test/image-to-video/*' => Http::response([
            'code' => 0,
            'data' => ['task_id' => 'task-1', 'task_status' => 'submitted'],
        ]),
        'https://kling.test/tasks/*' => Http::response([
            'code' => 0,
            'data' => [
                'task_id' => 'task-1',
                'task_status' => 'succeed',
                'task_result' => ['videos' => [['url' => 'https://cdn.test/clip.mp4']]],
            ],
        ]),
    ]);

    $provider = new KlingVideoProvider(Mockery::mock(StoragePort::class));

    $task = $provider->submit(klingRequest());
    $status = $provider->status('task-1');

    expect($task->providerTaskId)->toBe('task-1')
        ->and($task->status)->toBe('pending')
        ->and($status->status)->toBe('succeeded')
        ->and($status->outputUrl)->toBe('https://cdn.test/clip.mp4');

    Http::assertSent(static fn ($request): bool => str_contains($request->url(), '/image-to-video/kling-3.0')
        && $request->hasHeader('Authorization', 'Bearer test-key'));
});

it('fails closed when the provider is not configured', function (): void {
    config()->set('services.kling.api_key', '');

    $provider = new KlingVideoProvider(Mockery::mock(StoragePort::class));

    $provider->submit(klingRequest());
})->throws(VideoGenerationException::class);
