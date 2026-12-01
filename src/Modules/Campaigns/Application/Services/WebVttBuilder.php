<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Services;

use Illuminate\Support\Collection;
use Modules\Campaigns\Domain\Models\CampaignSceneRecord;

/**
 * The accessible counterpart of the SRT burned into the final MP4.
 *
 * WebVTT is the only format `<track>` accepts, and it is served by this app
 * (not a signed media URL) so it stays same-origin under
 * `media-src 'self'` and needs no CORS configuration on the bucket. The full
 * campaign track mirrors the burn-in (`on_screen_text ?: voiceover`); a single
 * scene clip uses the spoken line, because that is the clip's audio.
 */
final class WebVttBuilder
{
    /**
     * @param Collection<int, CampaignSceneRecord> $scenes
     */
    public function build(Collection $scenes, bool $singleScene = false): string
    {
        $cues = [];

        foreach ($scenes as $scene) {
            $text = $this->cueText(
                $singleScene ? $scene->voiceover : ($scene->onScreenText ?: $scene->voiceover),
            );

            if ($text === '') {
                continue;
            }

            $start = $singleScene ? 0.0 : (float) $scene->startTime;
            $end = $singleScene ? (float) $scene->duration : (float) $scene->endTime;

            $cues[] = ($singleScene ? 1 : $scene->sceneNumber)."\n"
                .$this->timestamp($start).' --> '.$this->timestamp($end)."\n"
                .$text;
        }

        return $cues === [] ? "WEBVTT\n\n" : "WEBVTT\n\n".implode("\n\n", $cues)."\n";
    }

    private function cueText(string $value): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $value));

        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function timestamp(float $seconds): string
    {
        $totalMs = max(0, (int) round($seconds * 1000));
        $hours = intdiv($totalMs, 3_600_000);
        $minutes = intdiv($totalMs % 3_600_000, 60_000);
        $secs = intdiv($totalMs % 60_000, 1000);
        $millis = $totalMs % 1000;

        return sprintf('%02d:%02d:%02d.%03d', $hours, $minutes, $secs, $millis);
    }
}
