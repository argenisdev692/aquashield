<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Campaigns\Application\Commands\GenerateCampaignHandler;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Data\GenerateCampaignData;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Modules\Campaigns\Infrastructure\Queue\GenerateCampaignJob;

uses(RefreshDatabase::class);

function campaignBrief(): GenerateCampaignData
{
    return new GenerateCampaignData(
        topic: 'Storm season roof inspection',
        provider: 'openai',
        language: 'en',
        businessGoal: 'leads',
        brandVoice: 'professional',
        funnelStage: 'bofu',
        platform: 'both',
        adFormat: 'lead_form',
        generateImages: false,
    );
}

it('reuses the campaign already in flight for the same brief', function (): void {
    $this->seed(RolePermissionSeeder::class);
    Queue::fake();

    $user = User::factory()->create();
    $handler = app(GenerateCampaignHandler::class);

    $first = $handler->handle(campaignBrief(), $user);
    $second = $handler->handle(campaignBrief(), $user);

    // One row, one billed dispatch: a double submit or a page refresh must not
    // start a second quality loop.
    expect($second->uuid)->toBe($first->uuid)
        ->and(CampaignEloquentModel::query()->count())->toBe(1);

    Queue::assertPushed(GenerateCampaignJob::class, 1);
});

it('creates a new campaign once the previous run has terminalised', function (): void {
    $this->seed(RolePermissionSeeder::class);
    Queue::fake();

    $user = User::factory()->create();
    $handler = app(GenerateCampaignHandler::class);

    $first = $handler->handle(campaignBrief(), $user);
    app(CampaignRepositoryPort::class)->update($first->uuid, ['status' => 'script_review']);

    $second = $handler->handle(campaignBrief(), $user);

    expect($second->uuid)->not->toBe($first->uuid)
        ->and(CampaignEloquentModel::query()->count())->toBe(2);

    Queue::assertPushed(GenerateCampaignJob::class, 2);
});

it('bounds the unique lock above the job timeout', function (): void {
    $job = new GenerateCampaignJob('campaign-uuid', campaignBrief());

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueId())->toBe('campaign-uuid')
        ->and($job->uniqueFor)->toBeGreaterThan(300);
});
