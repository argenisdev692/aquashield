/**
 * Per-platform artwork regeneration controller.
 *
 * Kept separate from the studio/list controllers: the editor is the only
 * consumer, and the 120-second render request has its own cancellation.
 */
import { useMutation, type UseMutationResult } from '@tanstack/react-query';
import { useEffect, useRef } from 'react';
import { requestJson } from '@/lib/http';
import { SLOW_REQUEST_TIMEOUT_MS } from './constants';
import { isRecord, unwrapData } from './payload';

export type SocialMediaContent = Modules.SocialMedia.Application.DTOs.SocialMediaContentData;

export interface RegeneratePlatformImageInput {
    uuid: string;
    platform: string;
    imageMode: 'full' | 'base';
}

const isContent = (value: unknown): value is SocialMediaContent =>
    isRecord(value) &&
    typeof value.uuid === 'string' &&
    typeof value.status === 'string' &&
    typeof value.topic === 'string';

const regeneratePlatformImage = async (
    input: RegeneratePlatformImageInput,
    signal: AbortSignal,
): Promise<SocialMediaContent> => {
    const data = unwrapData(
        await requestJson(`/social-media/${input.uuid}/platforms/${input.platform}/image`, {
            method: 'POST',
            body: { image_mode: input.imageMode },
            signal,
            timeoutMs: SLOW_REQUEST_TIMEOUT_MS,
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
    const abort = useRef<AbortController | null>(null);

    useEffect(
        () => () => {
            abort.current?.abort();
        },
        [],
    );

    return useMutation<SocialMediaContent, Error, RegeneratePlatformImageInput>({
        mutationFn: (input) => {
            abort.current?.abort();
            const controller = new AbortController();
            abort.current = controller;

            return regeneratePlatformImage(input, controller.signal);
        },
    });
}
