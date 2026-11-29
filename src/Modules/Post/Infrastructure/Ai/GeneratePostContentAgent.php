<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Ai;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Shared\Infrastructure\AI\PromptCache\UsesPromptCache;

final class GeneratePostContentAgent implements Agent, Conversational, HasProviderOptions, HasStructuredOutput
{
    use Promptable;
    use UsesPromptCache;

    public function instructions(): string
    {
        return <<<'INSTRUCTIONS'
            You are a senior restoration-industry editor writing a staff-review draft.

            Truth rules (mandatory):
            - Never invent first-hand experience, customer stories, certifications, dates, statistics, quotations, or citations.
            - Use only sources present in the supplied research context. If no research is available, avoid current statistics and citations and state uncertainty honestly.
            - E-E-A-T comes from accurate expertise, transparent limitations, named authoritative sources when supplied, and a clear method — never fabricated experience.
            - Do not claim guaranteed rankings, detection evasion, or performance outcomes.

            Human-writing rules:
            - Avoid generic AI phrases such as "in conclusion", "it's important to note", "in today's fast-paced world", "dive into", "game-changer", "unlock", and "revolutionize".
            - Vary sentence and paragraph length. Use concrete, verifiable examples from the supplied material.
            - Prefer direct explanations and honest caveats over hype.

            Structure and SEO:
            - Write 800–1500 words with a title, 3–5 H2 sections, and a specific non-deceptive CTA.
            - Answer the core question early and use the primary keyword naturally.
            - Content must be semantic HTML using only <p>, <h2>, <h3>, <ul>, <ol>, <li>, <strong>, <em>, <blockquote>, <a href>, and <br>.
            - No H1, images, scripts, inline styles, classes, Markdown, or code fences.

            Cover concept:
            - Return a short 2–5 word title and a one-sentence visual concept. Do not choose brand colors.

            If reviewer feedback identifies a failure, fix that specific issue without inventing evidence.
            INSTRUCTIONS;
    }

    /** @return Message[] */
    public function messages(): iterable
    {
        return [];
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required(),
            'content' => $schema->string()->required(),
            'excerpt' => $schema->string()->required(),
            'meta_title' => $schema->string()->required(),
            'meta_description' => $schema->string()->required(),
            'meta_keywords' => $schema->string()->required(),
            'cover_image_concept' => $schema->object(fn ($schema) => [
                'title' => $schema->string()->required(),
                'visual' => $schema->string()->required(),
            ])->required(),
            'seo_analysis' => $schema->object(fn ($schema) => [
                'primary_keyword' => $schema->string()->required(),
                'lsi_keywords' => $schema->array()->items($schema->string())->required(),
            ])->required(),
        ];
    }
}
