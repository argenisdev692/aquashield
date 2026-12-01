<?php

declare(strict_types=1);

use Modules\Campaigns\Domain\Enums\CampaignAssetStatus;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Models\CampaignAssetRecord;
use Modules\Campaigns\Domain\Models\CampaignTaskRecord;

it('projects an asset to the browser-safe fields', function (): void {
    $asset = new CampaignAssetRecord(
        uuid: 'asset-1',
        campaignUuid: 'campaign-1',
        sceneUuid: 'scene-1',
        type: CampaignAssetType::Image,
        status: CampaignAssetStatus::Ready,
        disk: 'r2',
        path: 'campaigns/private/image.webp',
        mime: 'image/webp',
        bytes: 123,
        provider: 'openai',
        model: 'gpt-image',
        prompt: 'secret prompt',
        meta: ['key' => 'value'],
    );

    $json = $asset->jsonSerialize();

    expect($json)
        ->toHaveKeys(['uuid', 'type', 'status', 'mime', 'bytes'])
        ->not->toHaveKeys([
            'path',
            'disk',
            'campaignUuid',
            'sceneUuid',
            'provider',
            'model',
            'prompt',
            'meta',
        ]);
});

it('projects a task without provider identifiers or request payloads', function (): void {
    $task = new CampaignTaskRecord(
        uuid: 'task-1',
        campaignUuid: 'campaign-1',
        sceneUuid: 'scene-1',
        type: 'video',
        provider: 'kling',
        providerTaskId: 'provider-task-1',
        status: 'processing',
        progress: 40,
        attempts: 1,
        idempotencyKey: 'secret-key',
        request: ['prompt' => 'secret'],
        errorCode: 'E1',
        errorMessage: 'provider detail',
        costMinor: 250,
    );

    $json = $task->jsonSerialize();

    expect($json)
        ->toHaveKeys(['uuid', 'sceneUuid', 'type', 'status', 'progress', 'attempts', 'costMinor'])
        ->not->toHaveKeys([
            'campaignUuid',
            'provider',
            'providerTaskId',
            'idempotencyKey',
            'request',
            'errorCode',
            'errorMessage',
        ]);
});
