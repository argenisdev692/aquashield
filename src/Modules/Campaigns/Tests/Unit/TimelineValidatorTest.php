<?php

declare(strict_types=1);

use Modules\Campaigns\Application\Services\TimelineValidator;
use Modules\Campaigns\Data\CampaignVideoPackageData;
use Modules\Campaigns\Data\CampaignVideoSceneData;
use Modules\Campaigns\Domain\Exceptions\InvalidStoryboardException;

function scene(int $number, int $start, int $end): CampaignVideoSceneData
{
    return new CampaignVideoSceneData(
        sceneNumber: $number,
        startTime: $start,
        endTime: $end,
        duration: $end - $start,
        voiceover: "Voiceover {$number}",
        visualDescription: "Visual {$number}",
        imagePrompt: "Image prompt {$number}",
        videoPrompt: "Video prompt {$number}",
        onScreenText: "Text {$number}",
        transition: 'cut',
    );
}

function package(array $scenes, int $target = 15): CampaignVideoPackageData
{
    return new CampaignVideoPackageData(
        scenes: $scenes,
        cleanScript: 'Script',
        soundSuggestion: 'Beat',
        targetDurationSeconds: $target,
    );
}

it('accepts a contiguous storyboard whose total matches the target', function (): void {
    (new TimelineValidator)->validate(package([
        scene(1, 0, 3),
        scene(2, 3, 10),
        scene(3, 10, 15),
    ]));

    expect(true)->toBeTrue();
});

it('rejects a gap between scenes', function (): void {
    (new TimelineValidator)->validate(package([
        scene(1, 0, 3),
        scene(2, 4, 10),
    ], 10));
})->throws(InvalidStoryboardException::class);

it('rejects a total that does not match the target', function (): void {
    (new TimelineValidator)->validate(package([
        scene(1, 0, 3),
        scene(2, 3, 14),
    ], 15));
})->throws(InvalidStoryboardException::class);

it('rejects a scene without an image or video prompt', function (): void {
    $broken = scene(1, 0, 5);
    $broken = new CampaignVideoSceneData(
        sceneNumber: 1,
        startTime: 0,
        endTime: 5,
        duration: 5,
        voiceover: 'Voice',
        visualDescription: 'Visual',
        imagePrompt: '',
        videoPrompt: 'Video',
        onScreenText: 'Text',
        transition: 'cut',
    );

    (new TimelineValidator)->validate(package([$broken], 5));
})->throws(InvalidStoryboardException::class);
