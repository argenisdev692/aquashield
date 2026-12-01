<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Media;

use Illuminate\Support\Str;
use Modules\Campaigns\Application\Ports\VideoAssemblerPort;
use Modules\Campaigns\Domain\Exceptions\VideoGenerationException;
use Modules\Campaigns\Domain\Models\CampaignAssemblyRequest;
use Modules\Campaigns\Domain\Models\SceneAssemblyInput;
use Shared\Domain\Ports\StoragePort;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * FFmpeg assembly: normalise every scene clip to the campaign canvas, concat in
 * storyboard order, pad/trim each voiceover to its scene duration, burn the
 * generated SRT and mint a thumbnail.
 *
 * All arguments go through Symfony Process as an ARRAY — never a shell string,
 * so a prompt or a filename cannot become a command.
 */
final readonly class FfmpegVideoAssembler implements VideoAssemblerPort
{
    public function __construct(private StoragePort $storage) {}

    public function assemble(CampaignAssemblyRequest $request): array
    {
        $ffmpeg = (string) config('services.ffmpeg.binary', 'ffmpeg');
        $work = storage_path('app/private/campaigns/'.(string) Str::uuid7());

        if (! is_dir($work) && ! mkdir($work, 0775, true) && ! is_dir($work)) {
            throw VideoGenerationException::provider('assembly-workdir');
        }

        try {
            [$width, $height] = $this->canvas($request->aspectRatio);
            $clips = [];
            $audio = [];
            $subtitleLines = [];
            $offset = 0.0;

            foreach ($request->scenes as $index => $scene) {
                $clips[] = $this->normaliseClip($ffmpeg, $scene, $index, $width, $height, $work);
                $audio[] = $this->normaliseVoiceover($ffmpeg, $scene, $index, $work);
                $subtitleLines[] = $this->srtBlock($scene, $index, $offset);
                $offset += $scene->duration();
            }

            $subtitleFile = $work.'/subtitles.srt';
            file_put_contents($subtitleFile, implode("\n", $subtitleLines));
            $hasSubtitles = trim(implode('', $subtitleLines)) !== '';

            $silent = $this->concatClips($ffmpeg, $clips, $work);
            $voice = $this->concatAudio($ffmpeg, array_values(array_filter($audio)), $offset, $work);
            $final = $this->renderFinal($ffmpeg, $silent, $voice, $hasSubtitles, $work);
            $thumbnail = $work.'/thumbnail.jpg';

            $this->run($ffmpeg, ['-y', '-ss', '1', '-i', $final, '-frames:v', '1', '-q:v', '2', $thumbnail], $work);

            $prefix = rtrim($request->outputPrefix, '/');
            $videoPath = $this->storage->putFromPath($prefix.'/final.mp4', $final, 'private');
            $thumbPath = $this->storage->putFromPath($prefix.'/thumbnail.jpg', $thumbnail, 'private');
            $srtPath = $this->storage->put($prefix.'/subtitles.srt', (string) file_get_contents($subtitleFile), 'private');

            return [
                'path' => $videoPath,
                'mime' => 'video/mp4',
                'bytes' => (int) (is_file($final) ? filesize($final) : 0),
                'duration_ms' => (int) round($offset * 1000),
                'thumbnail_path' => $thumbPath,
                'subtitle_path' => $srtPath,
            ];
        } finally {
            $this->deleteDirectory($work);
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function canvas(string $aspectRatio): array
    {
        return match ($aspectRatio) {
            '1:1' => [1080, 1080],
            '16:9' => [1920, 1080],
            default => [1080, 1920],
        };
    }

    private function normaliseClip(string $ffmpeg, SceneAssemblyInput $scene, int $index, int $width, int $height, string $work): string
    {
        $source = $work.'/clip_'.$index.'.mp4';
        $output = $work.'/normalised_'.$index.'.mp4';

        $this->storage->copyToLocal($scene->videoPath, $source);

        $filter = sprintf(
            'scale=%d:%d:force_original_aspect_ratio=decrease,pad=%d:%d:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=30,tpad=stop_mode=clone:stop_duration=60',
            $width,
            $height,
            $width,
            $height,
        );

        $this->run($ffmpeg, [
            '-y', '-i', $source,
            '-vf', $filter,
            '-t', (string) $scene->duration(),
            '-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20',
            '-pix_fmt', 'yuv420p', $output,
        ], $work);

        return $output;
    }

    private function normaliseVoiceover(string $ffmpeg, SceneAssemblyInput $scene, int $index, string $work): ?string
    {
        if ($scene->voiceoverPath === null || $scene->voiceoverPath === '') {
            return null;
        }

        $source = $work.'/voice_'.$index.'.mp3';
        $output = $work.'/voice_'.$index.'.wav';

        $this->storage->copyToLocal($scene->voiceoverPath, $source);

        $this->run($ffmpeg, [
            '-y', '-i', $source,
            '-af', 'apad,atrim=0:'.$scene->duration().',asetpts=N/SR/TB',
            '-ar', '48000', '-ac', '2', '-c:a', 'pcm_s16le', $output,
        ], $work);

        return $output;
    }

    private function srtBlock(SceneAssemblyInput $scene, int $index, float $offset): string
    {
        $text = trim((string) ($scene->subtitle ?? ''));

        if ($text === '') {
            return '';
        }

        $start = $this->timestamp($offset);
        $end = $this->timestamp($offset + $scene->duration());

        return ($index + 1)."\n{$start} --> {$end}\n{$text}\n";
    }

    private function timestamp(float $seconds): string
    {
        $whole = (int) floor($seconds);
        $millis = (int) round(($seconds - $whole) * 1000);

        return sprintf(
            '%02d:%02d:%02d,%03d',
            intdiv($whole, 3600),
            intdiv($whole % 3600, 60),
            $whole % 60,
            $millis,
        );
    }

    /**
     * @param list<string> $clips
     */
    private function concatClips(string $ffmpeg, array $clips, string $work): string
    {
        $list = $work.'/clips.txt';
        file_put_contents($list, implode("\n", array_map(
            static fn (string $clip): string => "file '".basename($clip)."'",
            $clips,
        )));

        $output = $work.'/silent.mp4';

        try {
            $this->run($ffmpeg, [
                '-y', '-f', 'concat', '-safe', '0', '-i', $list,
                '-c', 'copy', $output,
            ], $work);
        } catch (VideoGenerationException) {
            // Different encoders can produce the same nominal codec with
            // incompatible extradata; re-encode rather than fail the campaign.
            $this->run($ffmpeg, [
                '-y', '-f', 'concat', '-safe', '0', '-i', $list,
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20',
                '-pix_fmt', 'yuv420p', $output,
            ], $work);
        }

        return $output;
    }

    /**
     * @param list<string> $audio
     */
    private function concatAudio(string $ffmpeg, array $audio, float $total, string $work): string
    {
        $output = $work.'/voice.m4a';

        if ($audio === []) {
            $this->run($ffmpeg, [
                '-y', '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=stereo',
                '-t', (string) $total, '-c:a', 'aac', '-b:a', '192k', $output,
            ], $work);

            return $output;
        }

        $list = $work.'/audio.txt';
        file_put_contents($list, implode("\n", array_map(
            static fn (string $file): string => "file '".basename($file)."'",
            $audio,
        )));

        $this->run($ffmpeg, [
            '-y', '-f', 'concat', '-safe', '0', '-i', $list,
            '-c:a', 'aac', '-b:a', '192k', $output,
        ], $work);

        return $output;
    }

    private function renderFinal(string $ffmpeg, string $silent, string $voice, bool $hasSubtitles, string $work): string
    {
        $output = $work.'/final.mp4';

        $arguments = ['-y', '-i', $silent, '-i', $voice];

        if ($hasSubtitles) {
            // `subtitles=subtitles.srt` is relative to the process working
            // directory, which avoids Windows drive-letter escaping in the filter.
            $arguments = [
                ...$arguments,
                '-vf', "subtitles=subtitles.srt:force_style='FontName=DejaVu Sans,FontSize=20,PrimaryColour=&H00FFFFFF,OutlineColour=&H90000000,BorderStyle=1,Outline=1,Shadow=0'",
            ];
        }

        $arguments = [
            ...$arguments,
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '192k', '-shortest', '-movflags', '+faststart', $output,
        ];

        $this->run($ffmpeg, $arguments, $work);

        return $output;
    }

    /**
     * @param list<string> $arguments
     */
    private function run(string $binary, array $arguments, string $workdir): void
    {
        $process = new Process([$binary, ...$arguments], $workdir, null, null, 1800);
        $process->run();

        if (! $process->isSuccessful()) {
            throw VideoGenerationException::provider('ffmpeg');
        }
    }

    private function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        try {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );

            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }

            rmdir($directory);
        } catch (Throwable) {
            // A leftover temp directory is not worth failing a finished render.
        }
    }
}
