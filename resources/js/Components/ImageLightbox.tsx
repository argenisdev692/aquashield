/**
 * Full-screen viewer with zoom. `index` is the picture on show, `null` when
 * closed. The Base UI dialog traps the focus, locks the page scroll, closes on
 * Escape and hands the focus back; the arrows change picture, or move it while
 * zoomed. Focus starts on Close: the first toolbar button can be disabled.
 */
import { ChevronLeft, ChevronRight, LoaderCircle, X, ZoomIn, ZoomOut } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { cn } from '@/lib/utils';
import { MAX_ZOOM, MIN_ZOOM, useImageZoom } from './useImageZoom';

export interface LightboxImage {
    url: string;
    alt: string;
}

interface ImageLightboxProps {
    images: ReadonlyArray<LightboxImage>;
    title: string;
    index: number | null;
    onIndexChange: (index: number | null) => void;
    /** Offered when a picture fails, for links that expire: fetches fresh ones. */
    onRetry?: () => void;
}

type Status = 'loading' | 'ready' | 'failed';

export default function ImageLightbox({
    images,
    title,
    index,
    onIndexChange,
    onRetry,
}: ImageLightboxProps) {
    const image = index === null ? undefined : images[index];
    const close = useRef<HTMLButtonElement>(null);

    const step = (by: -1 | 1): void => {
        if (index !== null) {
            onIndexChange(Math.min(images.length - 1, Math.max(0, index + by)));
        }
    };

    const {
        scale,
        zoomed,
        transform,
        dragging,
        stageRef,
        imageRef,
        zoomIn,
        zoomOut,
        reset,
        handleKey,
        gestures,
    } = useImageZoom(image?.url, { onSwipe: step });
    const percent = `${Math.round(scale * 100)}%`;

    const [status, setStatus] = useState<Status>('loading');
    const [shown, setShown] = useState(image?.url);

    // Adjusted while rendering, so a new picture never shows the old outcome.
    if (shown !== image?.url) {
        setShown(image?.url);
        setStatus('loading');
    }

    const onKeyDown = (event: React.KeyboardEvent): void => {
        // Ctrl and Cmd with + or - belong to the browser's own zoom.
        if (event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        if (handleKey(event.key)) {
            event.preventDefault();
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            step(event.key === 'ArrowLeft' ? -1 : 1);
        }
    };

    return (
        <Dialog
            open={image !== undefined}
            onOpenChange={(open) => {
                if (!open) {
                    onIndexChange(null);
                }
            }}
        >
            <DialogContent
                className="top-0 left-0 flex h-dvh max-h-dvh max-w-none translate-x-0 translate-y-0 flex-col gap-3 overflow-hidden rounded-none p-3 sm:max-w-none sm:p-4"
                onKeyDown={onKeyDown}
                initialFocus={close}
                showCloseButton={false}
            >
                {/* Our own, first in the tab order and large enough for a thumb. */}
                <DialogClose
                    ref={close}
                    render={
                        <Button variant="ghost" size="icon-lg" className="absolute top-2 right-2" />
                    }
                >
                    <X aria-hidden="true" />
                    <span className="sr-only">Close</span>
                </DialogClose>

                <DialogHeader className="pr-12">
                    <DialogTitle className="truncate">{title}</DialogTitle>
                    <DialogDescription aria-live="polite">
                        Image {(index ?? 0) + 1} of {images.length}
                    </DialogDescription>
                </DialogHeader>

                <div
                    ref={stageRef}
                    data-lightbox-stage
                    aria-busy={status === 'loading' || undefined}
                    className={cn(
                        'relative min-h-0 flex-1 touch-none overflow-hidden rounded-lg bg-surface-100 select-none dark:bg-surface-800',
                        !zoomed ? 'cursor-zoom-in' : dragging ? 'cursor-grabbing' : 'cursor-grab',
                    )}
                    // Capturing the pointer would swallow the click on the retry button.
                    {...(status === 'failed' ? {} : gestures)}
                >
                    {status === 'failed' ? (
                        <div className="flex size-full cursor-default flex-col items-center justify-center gap-3 p-4 text-center">
                            <p role="alert">This image could not be loaded.</p>
                            {onRetry ? (
                                <Button type="button" variant="outline" onClick={onRetry}>
                                    Reload photos
                                </Button>
                            ) : null}
                        </div>
                    ) : image ? (
                        <img
                            key={image.url}
                            ref={imageRef}
                            src={image.url}
                            alt={image.alt}
                            draggable={false}
                            className={cn(
                                'size-full object-contain',
                                !dragging &&
                                    'transition-transform duration-150 motion-reduce:transition-none',
                            )}
                            style={{ transform }}
                            onLoad={() => setStatus('ready')}
                            onError={() => setStatus('failed')}
                        />
                    ) : null}
                    {status === 'loading' ? (
                        <LoaderCircle
                            className="pointer-events-none absolute inset-0 m-auto size-8 animate-spin text-aq-accent-text motion-reduce:animate-none"
                            aria-hidden="true"
                        />
                    ) : null}
                </div>

                {/* The button's name changes silently; this says the new level. */}
                <p role="status" className="sr-only">
                    Zoom {percent}
                </p>

                {/* `focusableWhenDisabled`: a button that loses focus drops the keyboard. */}
                <div className="flex flex-wrap items-center justify-center gap-2">
                    {images.length > 1 ? (
                        <Button
                            type="button"
                            variant="outline"
                            size="icon-lg"
                            aria-label="Previous image"
                            disabled={index === 0}
                            focusableWhenDisabled
                            onClick={() => step(-1)}
                        >
                            <ChevronLeft aria-hidden="true" />
                        </Button>
                    ) : null}
                    <Button
                        type="button"
                        variant="outline"
                        size="icon-lg"
                        aria-label="Zoom out"
                        disabled={scale <= MIN_ZOOM}
                        focusableWhenDisabled
                        onClick={zoomOut}
                    >
                        <ZoomOut aria-hidden="true" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="lg"
                        className="min-w-16 tabular-nums"
                        aria-label={`Reset zoom, now ${percent}`}
                        onClick={reset}
                    >
                        {percent}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon-lg"
                        aria-label="Zoom in"
                        disabled={scale >= MAX_ZOOM}
                        focusableWhenDisabled
                        onClick={zoomIn}
                    >
                        <ZoomIn aria-hidden="true" />
                    </Button>
                    {images.length > 1 ? (
                        <Button
                            type="button"
                            variant="outline"
                            size="icon-lg"
                            aria-label="Next image"
                            disabled={index === images.length - 1}
                            focusableWhenDisabled
                            onClick={() => step(1)}
                        >
                            <ChevronRight aria-hidden="true" />
                        </Button>
                    ) : null}
                </div>
            </DialogContent>
        </Dialog>
    );
}
