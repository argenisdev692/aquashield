<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Tests\Unit;

use Modules\SocialMedia\Application\DTOs\ScoreSetData;
use Tests\TestCase;

class ScoreSetDataTest extends TestCase
{
    public function test_it_hydrates_the_persisted_snake_case_score_payload(): void
    {
        $score = [
            'value' => 80,
            'threshold' => 70,
            'passes' => true,
            'factors' => ['hook_strength' => 4],
            'explanation' => 'Clear hook.',
        ];

        $scores = ScoreSetData::from([
            'human_writing_index' => $score,
            'virality_score' => $score,
            'engagement_score' => $score,
            'roi_score' => $score,
            'trend_alignment' => $score,
            'all_scores_pass' => true,
            'overall_average' => 80,
        ]);

        $this->assertSame(80, $scores->humanWritingIndex->value);
        $this->assertSame(70, $scores->viralityScore->threshold);
        $this->assertTrue($scores->allScoresPass);
        $this->assertSame(80, $scores->overallAverage);
    }
}
