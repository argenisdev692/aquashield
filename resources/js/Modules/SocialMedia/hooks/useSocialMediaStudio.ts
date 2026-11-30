/**
 * SocialMedia AI studio — the only network boundary for
 * `/social-media/ai/*` and idea generation. The page never builds a request or
 * reads a cookie; it consumes this controller.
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

export type SocialMediaIdea = Modules.SocialMedia.Application.DTOs.SocialMediaIdeaData;
export type SocialMediaTopicIdea = Modules.SocialMedia.Application.DTOs.SocialMediaTopicIdeaData;
export type SocialMediaContent = Modules.SocialMedia.Application.DTOs.SocialMediaContentData;
export type SocialMediaImageMode = Modules.SocialMedia.Domain.Enums.SocialMediaImageMode;
export type SocialMediaExport = Modules.SocialMedia.Application.DTOs.SocialMediaExportData;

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

const TOPICS_TIMEOUT_MS = 120_000;
const POLL_INTERVAL_MS = 2_500;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

const unwrapData = (payload: unknown): unknown => {
    if (!isRecord(payload) || !('data' in payload)) {
        throw new Error('The AI studio returned an unexpected payload.');
    }

    return payload.data;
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

const suggestTopics = async (input: SuggestTopicsInput): Promise<SocialMediaTopicIdea[]> => {
    const data = unwrapData(
        await requestJson('/social-media/ai/suggest-topics', {
            method: 'POST',
            body: { ...input, persist: true },
            timeoutMs: TOPICS_TIMEOUT_MS,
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

export interface QueueExportInput {
    search: string;
    status: string;
}

const isExport = (value: unknown): value is SocialMediaExport =>
    isRecord(value) &&
    typeof value.uuid === 'string' &&
    typeof value.status === 'string' &&
    (value.download_url === null || typeof value.download_url === 'string');

const queuePdfExport = async (input: QueueExportInput): Promise<SocialMediaExport> => {
    const data = unwrapData(
        await requestJson('/social-media/exports/pdf', {
            method: 'POST',
            body: {
                ...(input.search.trim() === '' ? {} : { search: input.search.trim() }),
                ...(input.status === '' ? {} : { status: input.status }),
            },
        }),
    );

    if (!isExport(data)) {
        throw new Error('The export service returned a payload this client cannot read.');
    }

    return data;
};

const fetchExport = async (uuid: string, signal: AbortSignal): Promise<SocialMediaExport> => {
    const data = unwrapData(await requestJson(`/social-media/exports/${uuid}`, { signal }));

    if (!isExport(data)) {
        throw new Error('The export service returned a payload this client cannot read.');
    }

    return data;
};

export const socialMediaExportQuery = (uuid: string | null) =>
    queryOptions({
        queryKey: ['social-media', 'export', uuid],
        enabled: uuid !== null,
        queryFn: async ({ signal }) => {
            if (uuid === null) {
                throw new Error('No export selected.');
            }

            return fetchExport(uuid, signal);
        },
        staleTime: 0,
        gcTime: 300_000,
        retry: 1,
        refetchInterval: (query) => {
            if (query.state.error !== null) {
                return false;
            }

            const exportState = query.state.data;

            return exportState !== undefined &&
                (exportState.status === 'queued' || exportState.status === 'processing')
                ? POLL_INTERVAL_MS
                : false;
        },
    });

export interface SocialMediaExportController {
    queue: UseMutationResult<SocialMediaExport, Error, QueueExportInput>;
    status: UseQueryResult<SocialMediaExport>;
    reset: () => void;
}

export interface RegeneratePlatformImageInput {
    uuid: string;
    platform: string;
    imageMode: 'full' | 'base';
}

const regeneratePlatformImage = async (
    input: RegeneratePlatformImageInput,
): Promise<SocialMediaContent> => {
    const data = unwrapData(
        await requestJson(`/social-media/${input.uuid}/platforms/${input.platform}/image`, {
            method: 'POST',
            body: { image_mode: input.imageMode },
            timeoutMs: TOPICS_TIMEOUT_MS,
        }),
    );

    if (!isContent(data)) {
        throw new Error('The image service returned a payload this client cannot read.');
    }

    return data;
};

export function useSocialMediaPlatformImage(): UseMutationResult<
    SocialMediaContent,
    Error,
    RegeneratePlatformImageInput
> {
    return useMutation<SocialMediaContent, Error, RegeneratePlatformImageInput>({
        mutationFn: regeneratePlatformImage,
    });
}

export function useSocialMediaExport(): SocialMediaExportController {
    const [exportUuid, setExportUuid] = useState<string | null>(null);
    const queue = useMutation<SocialMediaExport, Error, QueueExportInput>({
        mutationFn: queuePdfExport,
        onSuccess: (exportState) => setExportUuid(exportState.uuid),
    });
    const status = useQuery(socialMediaExportQuery(exportUuid));

    return {
        queue,
        status,
        reset: () => {
            setExportUuid(null);
            queue.reset();
        },
    };
}

export interface SocialMediaStudioController {
    suggest: UseMutationResult<SocialMediaTopicIdea[], Error, SuggestTopicsInput>;
    start: UseMutationResult<SocialMediaContent, Error, GenerateContentInput>;
    generation: UseQueryResult<SocialMediaContent>;
    isGenerating: boolean;
    reset: () => void;
}

export function useSocialMediaStudio(): SocialMediaStudioController {
    const [generationUuid, setGenerationUuid] = useState<string | null>(null);
    const suggest = useMutation<SocialMediaTopicIdea[], Error, SuggestTopicsInput>({
        mutationFn: suggestTopics,
    });
    const start = useMutation<SocialMediaContent, Error, GenerateContentInput>({
        mutationFn: startGeneration,
        onSuccess: (content) => setGenerationUuid(content.uuid),
    });
    const generation = useQuery(socialMediaGenerationQuery(generationUuid));
    const isGenerating =
        start.isPending ||
        (generation.data !== undefined && generation.data.status === 'generating');

    return {
        suggest,
        start,
        generation,
        isGenerating,
        reset: () => {
            setGenerationUuid(null);
            suggest.reset();
            start.reset();
        },
    };
}
