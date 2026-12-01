/**
 * SocialMedia AI studio — the network boundary for topic suggestions and
 * content generation. The page never builds a request or reads a cookie; it
 * consumes this controller.
 *
 * The active generation UUID is persisted in `sessionStorage` so a refresh (or
 * an idea switch) does not orphan the running quality loop. The query resumes
 * polling on the next mount; completed/needs-review output is still reachable
 * through the global status banner.
 */
import {
    queryOptions,
    useMutation,
    useQuery,
    type UseMutationResult,
    type UseQueryResult,
} from '@tanstack/react-query';
import { useCallback, useEffect, useRef, useState } from 'react';
import { requestJson } from '@/lib/http';
import { POLL_INTERVAL_MS, SLOW_REQUEST_TIMEOUT_MS } from './constants';
import { isRecord, unwrapData } from './payload';

export type SocialMediaTopicIdea = Modules.SocialMedia.Application.DTOs.SocialMediaTopicIdeaData;
export type SocialMediaContent = Modules.SocialMedia.Application.DTOs.SocialMediaContentData;
export type SocialMediaImageMode = Modules.SocialMedia.Domain.Enums.SocialMediaImageMode;

export interface SuggestTopicsInput {
    provider: string;
    language: string;
    niche: string;
    audience: string;
    business_goal: string;
}

export interface GenerateContentInput {
    topic: string;
    provider: string;
    language: string;
    business_goal: string;
    brand_voice: string;
    funnel_stage: string;
    angle: string;
    hook: string;
    key_trend: string;
    niche: string;
    audience: string;
    image_mode: SocialMediaImageMode;
    generate_voiceover: boolean;
}

const GENERATION_STORAGE_KEY = 'social-media:generation-uuid';

const readStoredGenerationUuid = (): string | null => {
    if (typeof window === 'undefined') {
        return null;
    }

    try {
        const stored = window.sessionStorage.getItem(GENERATION_STORAGE_KEY);

        return stored === null || stored === '' ? null : stored;
    } catch {
        return null;
    }
};

const storeGenerationUuid = (uuid: string | null): void => {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        if (uuid === null) {
            window.sessionStorage.removeItem(GENERATION_STORAGE_KEY);
        } else {
            window.sessionStorage.setItem(GENERATION_STORAGE_KEY, uuid);
        }
    } catch {
        // Private-mode storage can be unavailable; the in-memory state still works.
    }
};

const isTopicIdea = (value: unknown): value is SocialMediaTopicIdea =>
    isRecord(value) &&
    typeof value.title === 'string' &&
    typeof value.angle === 'string' &&
    typeof value.hook === 'string' &&
    typeof value.key_trend === 'string';

const isContent = (value: unknown): value is SocialMediaContent =>
    isRecord(value) &&
    typeof value.uuid === 'string' &&
    typeof value.status === 'string' &&
    typeof value.topic === 'string';

const suggestTopics = async (
    input: SuggestTopicsInput,
    signal: AbortSignal,
): Promise<SocialMediaTopicIdea[]> => {
    const data = unwrapData(
        await requestJson('/social-media/ai/suggest-topics', {
            method: 'POST',
            body: { ...input, persist: true },
            signal,
            timeoutMs: SLOW_REQUEST_TIMEOUT_MS,
        }),
    );

    if (!Array.isArray(data) || !data.every(isTopicIdea)) {
        throw new Error('The AI studio returned topics this client cannot read.');
    }

    return data;
};

const startGeneration = async (input: GenerateContentInput): Promise<SocialMediaContent> => {
    const data = unwrapData(
        await requestJson('/social-media/ai/generate-content', {
            method: 'POST',
            body: input,
        }),
    );

    if (!isContent(data)) {
        throw new Error('The AI studio returned a generation this client cannot read.');
    }

    return data;
};

const fetchGeneration = async (uuid: string, signal: AbortSignal): Promise<SocialMediaContent> => {
    const data = unwrapData(await requestJson(`/social-media/ai/${uuid}/status`, { signal }));

    if (!isContent(data)) {
        throw new Error('The AI studio returned a generation this client cannot read.');
    }

    return data;
};

export const socialMediaGenerationQuery = (uuid: string | null) =>
    queryOptions({
        queryKey: ['social-media', 'generation', uuid],
        enabled: uuid !== null,
        queryFn: async ({ signal }) => {
            if (uuid === null) {
                throw new Error('No generation selected.');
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

            return query.state.data?.status === 'generating' ? POLL_INTERVAL_MS : false;
        },
    });

export interface SocialMediaStudioController {
    suggest: UseMutationResult<SocialMediaTopicIdea[], Error, SuggestTopicsInput>;
    start: UseMutationResult<SocialMediaContent, Error, GenerateContentInput>;
    generation: UseQueryResult<SocialMediaContent>;
    isGenerating: boolean;
    reset: () => void;
}

export function useSocialMediaStudio(): SocialMediaStudioController {
    const [generationUuid, setGenerationUuidState] = useState<string | null>(() =>
        readStoredGenerationUuid(),
    );
    const suggestAbort = useRef<AbortController | null>(null);

    const setGenerationUuid = useCallback((uuid: string | null) => {
        setGenerationUuidState(uuid);
        storeGenerationUuid(uuid);
    }, []);

    useEffect(
        () => () => {
            suggestAbort.current?.abort();
        },
        [],
    );

    const suggest = useMutation<SocialMediaTopicIdea[], Error, SuggestTopicsInput>({
        mutationFn: (input) => {
            suggestAbort.current?.abort();
            const controller = new AbortController();
            suggestAbort.current = controller;

            return suggestTopics(input, controller.signal);
        },
    });
    const start = useMutation<SocialMediaContent, Error, GenerateContentInput>({
        mutationFn: startGeneration,
        onSuccess: (content) => setGenerationUuid(content.uuid),
    });
    const generation = useQuery(socialMediaGenerationQuery(generationUuid));
    const generationActive = generationUuid !== null;
    const isGenerating =
        start.isPending ||
        (generationActive &&
            (generation.isPending ||
                generation.isFetching ||
                generation.data?.status === 'generating'));

    return {
        suggest,
        start,
        generation,
        isGenerating,
        reset: () => {
            setGenerationUuid(null);
            suggestAbort.current?.abort();
            suggest.reset();
            start.reset();
        },
    };
}
