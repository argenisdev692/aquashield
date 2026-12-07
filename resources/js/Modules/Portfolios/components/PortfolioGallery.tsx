/**
 * The read-only gallery: a grid in the saved order, each image opening a larger
 * view with previous and next. Arrow keys work inside the viewer.
 */
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/Components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';

interface PortfolioGalleryProps {
    images: Modules.Portfolios.Data.PortfolioImageData[];
    title: string;
}

export default function PortfolioGallery({ images, title }: PortfolioGalleryProps) {
    const [current, setCurrent] = useState<number | null>(null);
    const image = current === null ? undefined : images[current];

    const step = (by: -1 | 1): void => {
        setCurrent((index) =>
            index === null ? index : Math.min(images.length - 1, Math.max(0, index + by)),
        );
    };

    const onKeyDown = (event: React.KeyboardEvent): void => {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            step(event.key === 'ArrowLeft' ? -1 : 1);
        }
    };

    if (images.length === 0) {
        return (
            <p className="text-sm text-surface-600 dark:text-surface-300">
                This portfolio has no images.
            </p>
        );
    }

    return (
        <>
            <ul
                className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4"
                aria-label={`${title} gallery`}
            >
                {images.map((item, index) => (
                    <li key={item.uuid}>
                        <button
                            type="button"
                            className="group block aspect-4/3 w-full overflow-hidden rounded-lg bg-surface-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus dark:bg-surface-800"
                            aria-label={`Open image ${index + 1} of ${images.length}`}
                            onClick={() => setCurrent(index)}
                        >
                            <img
                                src={item.url}
                                alt=""
                                width={320}
                                height={240}
                                loading="lazy"
                                decoding="async"
                                className="size-full object-contain transition-transform duration-200 group-hover:scale-103 motion-reduce:transition-none"
                            />
                        </button>
                    </li>
                ))}
            </ul>

            <Dialog
                open={current !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setCurrent(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-3xl" onKeyDown={onKeyDown}>
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                        <DialogDescription>
                            Image {(current ?? 0) + 1} of {images.length}
                        </DialogDescription>
                    </DialogHeader>
                    {image ? (
                        <img
                            src={image.url}
                            alt={`${title}, ${(current ?? 0) + 1} of ${images.length}`}
                            className="max-h-[70dvh] w-full rounded-lg bg-surface-100 object-contain dark:bg-surface-800"
                        />
                    ) : null}
                    <div className="flex justify-between gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={current === 0}
                            onClick={() => step(-1)}
                        >
                            <ChevronLeft className="size-4" aria-hidden="true" />
                            Previous
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={current === images.length - 1}
                            onClick={() => step(1)}
                        >
                            Next
                            <ChevronRight className="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
