<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Services;

use Modules\Campaigns\Data\CampaignVideoPackageData;
use Modules\Campaigns\Domain\Exceptions\InvalidStoryboardException;

/**
 * The timeline contract. A model can return plausible prose and an impossible
 * edit; this is the line that stops it before any provider is billed.
 */
final readonly class TimelineValidator
{
    public function validate(CampaignVideoPackageData $package): void
    {
        $scenes = $package->scenes;

        if ($scenes === []) {
            throw InvalidStoryboardException::reason('no scenes were generated.');
        }

        if ($package->targetDurationSeconds < 5 || $package->targetDurationSeconds > 120) {
            throw InvalidStoryboardException::reason('target duration is outside 5–120 seconds.');
        }

        $cursor = 0;

        foreach ($scenes as $index => $scene) {
            $expectedNumber = $index + 1;

            if ($scene->sceneNumber !== $expectedNumber) {
                throw InvalidStoryboardException::reason("scene {$expectedNumber} is numbered {$scene->sceneNumber}.");
            }

            if ($scene->startTime !== $cursor) {
                throw InvalidStoryboardException::reason("scene {$expectedNumber} starts at {$scene->startTime}, expected {$cursor}.");
            }

            if ($scene->endTime <= $scene->startTime) {
                throw InvalidStoryboardException::reason("scene {$expectedNumber} has a non-positive window.");
            }

            if ($scene->duration !== $scene->endTime - $scene->startTime) {
                throw InvalidStoryboardException::reason("scene {$expectedNumber} duration does not match its window.");
            }

            if (trim($scene->voiceover) === '' || trim($scene->imagePrompt) === '' || trim($scene->videoPrompt) === '') {
                throw InvalidStoryboardException::reason("scene {$expectedNumber} is missing narration or a prompt.");
            }

            $cursor = $scene->endTime;
        }

        if ($cursor !== $package->targetDurationSeconds) {
            throw InvalidStoryboardException::reason(
                "the scenes end at {$cursor}s but the target is {$package->targetDurationSeconds}s."
            );
        }
    }
}
