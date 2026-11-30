/**
 * Post AI studio — the only network boundary for `/posts/ai/*`.
 *
 * Topic ideation is a synchronous, billed research call. Generation is queued:
 * the POST answers `202` with a record, then this hook polls its owner-scoped
 * status until `is_terminal`. The page never builds a request or reads a
 * cookie; it consumes this controller.
 */
import {
    queryOptions,
    useMutation,
    useQuery,
    type UseMutationResult,
    type UseQueryResult,
} from '@tanstack/react-query';
import { useState } from 'react';
import { requestJson } from '@/lib/http';

export type PostAiOptions = Modules.Post.Application.DTOs.PostAiOptionsData;
export type PostAiProviderOption = Modules.Post.Application.DTOs.PostAiProviderOptionData;
export type PostAiTopicIdea = Modules.Post.Application.DTOs.PostTopicIdeaData;
export type PostAiGeneration = Modules.Post.Application.DTOs.PostAiGenerationData;
export type PostAiDraft = Modules.Post.Application.DTOs.GeneratedPostContentData;
export type PostImageMode = Modules.Post.Domain.Enums.PostImageMode;

export interface SuggestTopicsInput {
    category_uuid: string;
    topic: string | null;
    provider: string | null;
}

export interface StartGenerationInput {
    topic: string;
    angle: string | null;
    key_trend: string | null;
    image_mode: PostImageMode;
    provider: string | null;
}

const TOPICS_TIMEOUT_MS = 120_000;
const POLL_INTERVAL_MS = 2_500;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

const isTopicIdea = (value: unknown): value is PostAiTopicIdea =>
    isRecord(value) &&
    typeof value.title === 'string' &&
    typeof value.angle === 'string' &&
    typeof value.hook === 'string' &&
    typeof value.key_trend === 'string';

const isGeneration = (value: unknown): value is PostAiGeneration =>
    isRecord(value) &&
    typeof value.uuid === 'string' &&
    typeof value.status === 'string' &&
    typeof value.label === 'string' &&
    typeof value.progress === 'number' &&
    typeof value.is_terminal === 'boolean' &&
    (value.result === null || isRecord(value.result));

const unwrapData = (payload: unknown): unknown => {
    if (!isRecord(payload) || !('data' in payload)) {
        throw new Error('The AI studio returned an unexpected payload.');
    }

    return payload.data;
};

const suggestTopics = async (input: SuggestTopicsInput): Promise<PostAiTopicIdea[]> => {
    const data = unwrapData(
        await requestJson('/posts/ai/topics', {
            method: 'POST',
            body: input,
            timeoutMs: TOPICS_TIMEOUT_MS,
        }),
    );

    if (!Array.isArray(data) || !data.every(isTopicIdea)) {
        throw new Error('The AI studio returned topics this client cannot read.');
    }

    return data;
};

const startGeneration = async (input: StartGenerationInput): Promise<PostAiGeneration> => {
    const data = unwrapData(
        await requestJson('/posts/ai/generate', { method: 'POST', body: input }),
    );

    if (!isGeneration(data)) {
        throw new Error('The AI studio returned a generation this client cannot read.');
    }

    return data;
};

const fetchGeneration = async (uuid: string, signal: AbortSignal): Promise<PostAiGeneration> => {
    const data = unwrapData(await requestJson(`/posts/ai/generations/${uuid}`, { signal }));

    if (!isGeneration(data)) {
        throw new Error('The AI studio returned a generation this client cannot read.');
    }

    return data;
};

export const postAiGenerationQuery = (uuid: string | null) =>
    queryOptions({
        queryKey: ['post-ai', 'generation', uuid],
        enabled: uuid !== null,
        queryFn: async ({ signal }) => {
            if (uuid === null) {
                throw new Error('No AI generation selected.');
            }

            return fetchGeneration(uuid, signal);
        },
        staleTime: 0,
        gcTime: 300_000,
        retry: 1,
        refetchInterval: (query) => {
            if (query.state.error !== null) {
                return false;
            }

            const generation = query.state.data;

            return generation !== undefined && !generation.is_terminal ? POLL_INTERVAL_MS : false;
        },
    });

export interface PostAiStudioController {
    topics: UseMutationResult<PostAiTopicIdea[], Error, SuggestTopicsInput>;
    start: UseMutationResult<PostAiGeneration, Error, StartGenerationInput>;
    generation: UseQueryResult<PostAiGeneration>;
    isGenerating: boolean;
    reset: () => void;
}

export function usePostAiStudio(): PostAiStudioController {
    const [generationUuid, setGenerationUuid] = useState<string | null>(null);
    const topics = useMutation<PostAiTopicIdea[], Error, SuggestTopicsInput>({
        mutationFn: suggestTopics,
    });
    const start = useMutation<PostAiGeneration, Error, StartGenerationInput>({
        mutationFn: startGeneration,
        onSuccess: (generation) => setGenerationUuid(generation.uuid),
    });
    const generation = useQuery(postAiGenerationQuery(generationUuid));
    const isGenerating =
        start.isPending || (generation.data !== undefined && !generation.data.is_terminal);

    return {
        topics,
        start,
        generation,
        isGenerating,
        reset: () => {
            setGenerationUuid(null);
            start.reset();
            topics.reset();
        },
    };
}
