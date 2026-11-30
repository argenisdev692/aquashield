// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { PostAiGeneration, PostAiOptions } from '@/Modules/Post/hooks/usePostAiStudio';

const { controller, mutateTopics, mutateStart, reset } = vi.hoisted(() => ({
    controller: {} as Record<string, unknown>,
    mutateTopics: vi.fn<(input: unknown) => void>(),
    mutateStart: vi.fn<(input: unknown) => void>(),
    reset: vi.fn<() => void>(),
}));

vi.mock('../hooks/usePostAiStudio', () => ({
    usePostAiStudio: () => controller,
}));

import PostAiStudio from './PostAiStudio';

const aiOptions: PostAiOptions = {
    providers: [
        {
            value: 'anthropic',
            label: 'Anthropic · claude-test',
            model: 'claude-test',
            is_default: true,
            configured: true,
            reserved_for_evaluation: false,
        },
        {
            value: 'openai',
            label: 'OpenAI · gpt-test',
            model: 'gpt-test',
            is_default: false,
            configured: true,
            reserved_for_evaluation: true,
        },
        {
            value: 'gemini',
            label: 'Google Gemini · gemini-test',
            model: 'gemini-test',
            is_default: false,
            configured: false,
            reserved_for_evaluation: false,
        },
    ],
    default_provider: 'anthropic',
    image_provider: 'openai',
    image_model: 'gpt-image-test',
    image_size: '3:2',
    max_iterations: 5,
    daily_generations: 20,
    daily_topic_requests: 40,
};

const generation: PostAiGeneration = {
    uuid: '0192f0c0-0000-7000-8000-0000000000aa',
    topic: 'Roofing failure patterns',
    provider: 'anthropic',
    model: 'claude-test',
    image_mode: 'full',
    status: 'completed',
    label: 'Draft ready',
    stage_message: null,
    progress: 100,
    iteration: 2,
    max_iterations: 5,
    is_terminal: true,
    result: {
        title: 'Roofing failure patterns',
        content: '<p>Body</p>',
        excerpt: 'Excerpt',
        meta_title: 'SEO title',
        meta_description: 'SEO description',
        meta_keywords: 'roofing',
        image_mode: 'full',
        cover_image_path: 'posts/ai/cover.webp',
        cover_image_url: 'https://example.com/cover.webp',
        image_prompts: { background: 'bg', content: 'content' },
        provider: 'anthropic',
        seo_score: 90,
        eeat_score: 88,
        virality_score: 70,
        roi_score: 75,
        human_writing_index: 85,
        ai_detection_risk: 12,
        all_scores_pass: true,
        iterations_required: 2,
        quality_warning: false,
        quality_warning_message: null,
        overall_score_avg: 82,
        scores: { seo_score: 90 },
        eeat_analysis: {
            experience_signals: [],
            expertise_signals: [],
            authoritativeness_signals: [],
            trustworthiness_signals: [],
        },
        optimization_suggestions: [],
        seo_analysis: { primary_keyword: 'roofing', lsi_keywords: [] },
        evaluator_provider: 'openai',
        image_error: null,
    },
    error_message: null,
};

const mount = () => {
    controller.topics = {
        mutate: mutateTopics,
        isPending: false,
        data: undefined,
        error: null,
        reset,
    };
    controller.start = { mutate: mutateStart, isPending: false, error: null, reset };
    controller.generation = { data: undefined, error: null };
    controller.isGenerating = false;
    controller.reset = reset;
};

beforeEach(() => {
    mutateTopics.mockReset();
    mutateStart.mockReset();
    reset.mockReset();
    mount();
});

afterEach(cleanup);

describe('PostAiStudio', () => {
    it('labels the default provider and disables the evaluator and unconfigured ones', () => {
        render(
            <PostAiStudio
                aiOptions={aiOptions}
                categoryUuid="0192f0c0-0000-7000-8000-000000000001"
                onApply={vi.fn<(draft: unknown, uuid: string) => void>()}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Generate a draft' }));

        expect(screen.getByText('Anthropic · claude-test — default')).toBeTruthy();
        expect(screen.getByRole('dialog')).toBeTruthy();
    });

    it('sends the selected provider, cover mode and topic to the generator', () => {
        render(
            <PostAiStudio
                aiOptions={aiOptions}
                categoryUuid="0192f0c0-0000-7000-8000-000000000001"
                onApply={vi.fn<(draft: unknown, uuid: string) => void>()}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Generate a draft' }));
        fireEvent.change(screen.getByLabelText(/Topic/), {
            target: { value: '  Roofing failure patterns  ' },
        });
        fireEvent.change(screen.getByLabelText('Angle'), { target: { value: 'Prevention' } });
        fireEvent.change(screen.getByLabelText('Key trend'), {
            target: { value: 'Predictive inspections' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Generate draft and cover' }));

        expect(mutateStart).toHaveBeenCalledWith({
            topic: 'Roofing failure patterns',
            angle: 'Prevention',
            key_trend: 'Predictive inspections',
            image_mode: 'full',
            provider: 'anthropic',
        });
    });

    it('requests topic ideas for the current category', () => {
        render(
            <PostAiStudio
                aiOptions={aiOptions}
                categoryUuid="0192f0c0-0000-7000-8000-000000000001"
                onApply={vi.fn<(draft: unknown, uuid: string) => void>()}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Generate a draft' }));
        fireEvent.click(screen.getByRole('button', { name: 'Find topics' }));

        expect(mutateTopics).toHaveBeenCalledWith({
            category_uuid: '0192f0c0-0000-7000-8000-000000000001',
            topic: null,
            provider: 'anthropic',
        });
    });

    it('applies a finished draft with its generation reference', () => {
        const onApply = vi.fn<(draft: unknown, uuid: string) => void>();
        controller.generation = { data: generation, error: null };

        render(
            <PostAiStudio
                aiOptions={aiOptions}
                categoryUuid="0192f0c0-0000-7000-8000-000000000001"
                onApply={onApply}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Generate a draft' }));
        fireEvent.click(screen.getByRole('button', { name: 'Use this draft' }));

        expect(onApply).toHaveBeenCalledWith(generation.result, generation.uuid);
    });

    it('blocks generation when the default provider is reserved for review', () => {
        controller.generation = { data: undefined, error: null };

        render(
            <PostAiStudio
                aiOptions={{
                    ...aiOptions,
                    default_provider: 'openai',
                    providers: aiOptions.providers.map((option) => ({
                        ...option,
                        is_default: option.value === 'openai',
                        reserved_for_evaluation: option.value === 'openai',
                    })),
                }}
                categoryUuid="0192f0c0-0000-7000-8000-000000000001"
                onApply={vi.fn<(draft: unknown, uuid: string) => void>()}
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Generate a draft' }));
        fireEvent.change(screen.getByLabelText(/Topic/), {
            target: { value: 'Roofing failure patterns' },
        });

        expect(screen.getByRole('status').textContent).toContain('reserved for the independent');
        expect(
            (screen.getByRole('button', { name: 'Generate draft and cover' }) as HTMLButtonElement)
                .disabled,
        ).toBe(true);
    });
});
