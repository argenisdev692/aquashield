/**
 * A large photo preview that opens the viewer. A click on the picture is a
 * shortcut; `ViewImageButton` is the control for keyboard and screen readers.
 *
 * Pass `viewLabel` and the preview draws that button itself. In a sortable list
 * leave it out and render `ViewImageButton` in `renderOverlay`: inside the drag
 * handle a button would be hidden from screen readers and could start a drag.
 */
import { Maximize2 } from 'lucide-react';
import { useRef } from 'react';
import { cn } from '@/lib/utils';

/**
 * Large photo tiles. The columns follow the width of the container, not of the
 * viewport: an album in a third of the page must not shrink to thumbnails.
 */
export const PHOTO_GRID = 'grid grid-cols-[repeat(auto-fill,minmax(min(100%,16rem),1fr))] gap-3';

interface ViewImageButtonProps {
    /** The accessible name, for example "View image 2". */
    label: string;
    onClick: () => void;
    className?: string;
    ref?: React.Ref<HTMLButtonElement>;
}

export function ViewImageButton({ label, onClick, className, ref }: ViewImageButtonProps) {
    return (
        <button
            ref={ref}
            type="button"
            aria-label={label}
            className={cn(
                'absolute top-1.5 right-1.5 flex size-8 cursor-zoom-in items-center justify-center rounded-full bg-aq-void/60 text-aq-ink transition-colors duration-150 hover:bg-aq-void/80 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none',
                className,
            )}
            onClick={(event) => {
                event.stopPropagation();
                // Safari does not focus a clicked button; the viewer returns there.
                event.currentTarget.focus();
                onClick();
            }}
        >
            <Maximize2 className="size-4" aria-hidden="true" />
        </button>
    );
}

interface ImagePreviewProps {
    src: string;
    alt: string;
    onView: () => void;
    viewLabel?: string;
    /** `contain` shows the whole picture; `cover` fills the tile and crops. */
    fit?: 'cover' | 'contain';
    className?: string;
    /** Badges over the picture. */
    children?: React.ReactNode;
}

export default function ImagePreview({
    src,
    alt,
    onView,
    viewLabel,
    fit = 'cover',
    className,
    children,
}: ImagePreviewProps) {
    const button = useRef<HTMLButtonElement>(null);

    return (
        <div
            className={cn(
                'relative aspect-4/3 w-full cursor-zoom-in overflow-hidden rounded-lg bg-surface-100 dark:bg-surface-800',
                className,
            )}
            onClick={() => {
                button.current?.focus();
                onView();
            }}
        >
            <img
                src={src}
                alt={alt}
                width={640}
                height={480}
                loading="lazy"
                decoding="async"
                draggable={false}
                className={cn(
                    'size-full select-none',
                    fit === 'contain' ? 'object-contain' : 'object-cover',
                )}
            />
            {viewLabel ? <ViewImageButton ref={button} label={viewLabel} onClick={onView} /> : null}
            {children}
        </div>
    );
}
