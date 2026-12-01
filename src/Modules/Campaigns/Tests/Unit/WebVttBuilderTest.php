<?php

declare(strict_types=1);

use Modules\Campaigns\Application\Services\WebVttBuilder;
use Modules\Campaigns\Domain\Enums\CampaignSceneStatus;
use Modules\Campaigns\Domain\Models\CampaignSceneRecord;

function campaignScene(int $number, int $start, int $end, string $voiceover, ?string $onScreenText = null): CampaignSceneRecord
{
    return new CampaignSceneRecord(
        uuid: 'scene-'.$number,
        campaignUuid: 'campaign',
        sceneNumber: $number,
        startTime: $start,
        endTime: $end,
        duration: $end - $start,
        voiceover: $voiceover,
        visualDescription: 'Visual',
        imagePrompt: 'Image',
        videoPrompt: 'Video',
        onScreenText: $onScreenText,
        transition: 'cut',
        status: CampaignSceneStatus::VideoReady,
    );
}

it('writes one WebVTT cue per storyboard row', function (): void {
    $vtt = (new WebVttBuilder)->build(collect([
        campaignScene(1, 0, 5, 'A storm just hit your roof.'),
        campaignScene(2, 5, 11, 'We handle the insurance claim.', 'Free inspection'),
    ]));

    expect($vtt)->toBe(
        "WEBVTT\n\n1\n00:00:00.000 --> 00:00:05.000\nA storm just hit your roof.\n\n".
        "2\n00:00:05.000 --> 00:00:11.000\nFree inspection\n",
    );
});

it('uses the spoken line for a single scene clip', function (): void {
    $vtt = (new WebVttBuilder)->build(
        collect([campaignScene(1, 0, 7, 'Spoken line', 'On-screen text')]),
        true,
    );

    expect($vtt)->toBe("WEBVTT\n\n1\n00:00:00.000 --> 00:00:07.000\nSpoken line\n");
});

it('escapes cue markup and collapses line breaks', function (): void {
    $vtt = (new WebVttBuilder)->build(collect([
        campaignScene(1, 0, 5, "  <b>Free</b> inspection\n& claim help  "),
    ]));

    expect($vtt)->toContain('&lt;b&gt;Free&lt;/b&gt; inspection &amp; claim help')
        ->not->toContain('<b>');
});

it('stays a valid document when nothing is spoken', function (): void {
    expect((new WebVttBuilder)->build(collect([campaignScene(1, 0, 5, '   ')])))
        ->toBe("WEBVTT\n\n");
});
