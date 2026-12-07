/**
 * The gallery of one portfolio: the order the user is arranging, and the three
 * writes the server offers (reorder, upload, remove). The only network boundary
 * of the gallery screens.
 *
 * Every change is written as it is made; there is no draft to save or lose.
 *
 * - The order is derived, never copied: `order` holds the arrangement still on
 *   its way to the server (or `null` for the server's), and `items` applies it
 *   to the images the server sent. That is the optimistic state, and clearing
 *   it is the rollback. A fresh prop never fights a local copy.
 * - Reorders go out one at a time and coalesce. Inertia cancels the visit still
 *   in flight when another starts, and a cancelled request may still reach the
 *   server after its successor, so a second move waits and only the latest
 *   arrangement is sent.
 * - An upload or a removal waits for the gallery to be idle, for the same reason.
 */
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { interruptibleWriteHandlers } from '@/lib/inertia-errors';
import { imagesSchema, PORTFOLIO_MAX_IMAGES } from '../schemas/portfolio';

type PortfolioImage = Modules.Portfolios.Data.PortfolioImageData;
type WriteOptions = Parameters<typeof router.put>[2];

export type GalleryPhase = 'reorder' | 'upload' | 'remove';

/** `id` is the image uuid: the key `SortableList` needs. */
export interface GalleryItem {
    id: string;
    url: string;
}

interface WriteHandlers {
    onSuccess?: () => void;
    onFinish?: () => void;
    onProgress?: (percent: number) => void;
}

export function usePortfolioGallery(portfolioUuid: string, images: readonly PortfolioImage[]) {
    const [order, setOrder] = useState<readonly string[] | null>(null);
    const [writing, setWriting] = useState<GalleryPhase | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    /** Upload progress in percent while an upload runs. */
    const [progress, setProgress] = useState(0);
    // Read by event handlers only, never during render.
    const phase = useRef<GalleryPhase | null>(null);
    const latestOrder = useRef<readonly string[]>([]);
    const reorderQueued = useRef(false);

    const serverItems: GalleryItem[] = images.map((image) => ({ id: image.uuid, url: image.url }));
    const byId = new Map(serverItems.map((item) => [item.id, item]));
    const items: GalleryItem[] =
        order === null
            ? serverItems
            : [
                  ...order.flatMap((id) => byId.get(id) ?? []),
                  ...serverItems.filter((item) => !order.includes(item.id)),
              ];

    const remaining = Math.max(0, PORTFOLIO_MAX_IMAGES - items.length);
    const busy = writing !== null;
    const base = `/portfolios/${encodeURIComponent(portfolioUuid)}/images`;

    const write = (
        next: GalleryPhase,
        send: (options: WriteOptions) => void,
        handlers: WriteHandlers,
        fallback: string,
    ): void => {
        phase.current = next;
        setWriting(next);
        setFailure(null);
        send({
            preserveScroll: true,
            // The details form on the same screen keeps its unsaved draft.
            preserveState: true,
            ...interruptibleWriteHandlers(setFailure, fallback),
            onProgress: (event) => handlers.onProgress?.(event?.percentage ?? 0),
            onSuccess: () => handlers.onSuccess?.(),
            onFinish: () => {
                phase.current = null;
                setWriting(null);
                handlers.onFinish?.();
            },
        });
    };

    const sendOrder = (): void => {
        write(
            'reorder',
            (options) => router.put(`${base}/order`, { order: [...latestOrder.current] }, options),
            {
                onFinish: () => {
                    if (reorderQueued.current) {
                        reorderQueued.current = false;
                        sendOrder();

                        return;
                    }

                    // Saved: the props now carry this order. Failed: show the server's.
                    setOrder(null);
                },
            },
            'The new order could not be saved. It was put back.',
        );
    };

    /** The new arrangement, from `SortableList`. It shows at once and is saved behind it. */
    const arrange = (next: readonly GalleryItem[]): void => {
        if (phase.current !== null && phase.current !== 'reorder') {
            return;
        }

        const ids = next.map((item) => item.id);

        latestOrder.current = ids;
        setOrder(ids);

        if (phase.current === 'reorder') {
            reorderQueued.current = true;

            return;
        }

        sendOrder();
    };

    /**
     * Checks the files against the server's rules, then uploads them. Returns the
     * first problem, or `null` when the upload started (or there was nothing to do).
     */
    const upload = (files: readonly File[], onDone?: () => void): string | null => {
        if (phase.current !== null || files.length === 0) {
            return null;
        }

        if (files.length > remaining) {
            return `Add at most ${remaining} more ${remaining === 1 ? 'image' : 'images'}.`;
        }

        const checked = imagesSchema.safeParse([...files]);

        if (!checked.success) {
            return checked.error.issues[0]?.message ?? 'Choose JPEG, PNG or WebP images.';
        }

        setProgress(0);
        write(
            'upload',
            (options) =>
                router.post(base, { images: [...files] }, { ...options, forceFormData: true }),
            { onProgress: setProgress, onSuccess: onDone },
            'The images could not be uploaded. Try again.',
        );

        return null;
    };

    const remove = (imageUuid: string, onDone: () => void): void => {
        if (phase.current !== null) {
            return;
        }

        write(
            'remove',
            (options) => router.delete(`${base}/${encodeURIComponent(imageUuid)}`, options),
            { onSuccess: onDone },
            'The image could not be removed. Try again.',
        );
    };

    return { items, remaining, writing, busy, progress, failure, arrange, upload, remove };
}
