<?php

declare(strict_types=1);

namespace Modules\Post\Application\Ports;

use Modules\Post\Application\DTOs\PostTopicIdeaData;
use Modules\Post\Application\DTOs\SuggestPostTopicsData;

interface PostTopicIdeatorPort
{
    /** @return list<PostTopicIdeaData> */
    public function suggestTopics(SuggestPostTopicsData $data): array;
}
