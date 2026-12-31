/**
 * The gallery editor of one portfolio. Every change is written as it is made:
 * a move (drag, arrow keys or the earlier/later buttons) is saved behind the new
 * order, chosen images upload at once, and a removal asks first. The first image
 * is the cover.
 */
import { Trash2 } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FormAlert, ImagesDropzone, SortableList } from '@/Components/Forms';
import ImageLightbox from '@/Components/ImageLightbox';
import ImagePreview, { ViewImageButton } from '@/Components/ImagePreview';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { usePortfolioGallery, type GalleryItem } from '../hooks/usePortfolioGallery';
import { PORTFOLIO_MAX_IMAGE_MB, PORTFOLIO_MAX_IMAGES } from '../schemas/portfolio';

interface PortfolioGalleryManagerProps {
    portfolioUuid: string;
    images: Modules.Portfolios.Data.PortfolioImageData[];
}

const SIZE_HINT = `JPEG, PNG or WebP, up to ${PORTFOLIO_MAX_IMAGE_MB} MB each.`;

/** A stable identity: the dropzone never keeps files here, they go straight up. */
const NO_FILES: File[] = [];

export default function PortfolioGalleryManager({
    portfolioUuid,
    images,
}: PortfolioGalleryManagerProps) {
    const gallery = usePortfolioGallery(portfolioUuid, images);
    const { items, writing, busy, progress, failure, remaining } = gallery;
    const headingId = useId();
    const regionRef = useRef<HTMLElement>(null);
    const [pendingRemoval, setPendingRemoval] = useState<GalleryItem | null>(null);
    const [uploadError, setUploadError] = useState<string | undefined>(undefined);
    // A removed image takes its button with it, so focus needs somewhere that stays.
    const [removed, setRemoved] = useState(false);
    const [announcement, setAnnouncement] = useState('');
    const [viewing, setViewing] = useState<number | null>(null);

    const altOf = (index: number): string =>
        `${index === 0 ? 'Cover' : 'Gallery'} item ${index + 1}`;
    const position = (item: GalleryItem): number => items.indexOf(item) + 1;
    const itemLabel = (item: GalleryItem): string => `image ${position(item)}`;

    /*
     * The dropzone reports what was just chosen. Nothing is kept: the files go
     * straight to the server, so the field always reads as empty.
     */
    const onChosen = (files: File[]): void => {
        const problem = gallery.upload(files, () => {
            setAnnouncement(`${files.length} ${files.length === 1 ? 'image' : 'images'} added.`);
        });

        setUploadError(problem ?? undefined);
        setAnnouncement(problem === null && files.length > 0 ? 'Uploading images…' : '');
    };

    const confirmRemoval = (): void => {
        if (pendingRemoval === null) {
            return;
        }

        gallery.remove(pendingRemoval.id, () => {
            setRemoved(true);
            setPendingRemoval(null);
            setAnnouncement('Image removed.');
        });
    };

    return (
        <>
            <section
                ref={regionRef}
                tabIndex={-1}
                aria-labelledby={headingId}
                aria-busy={busy || undefined}
                className="rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus"
            >
                <Card>
                    <CardHeader>
                        <CardTitle id={headingId} className="flex flex-wrap items-center gap-2">
                            Gallery
                            <Tag variant="outline">
                                {items.length} of {PORTFOLIO_MAX_IMAGES} images
                            </Tag>
                        </CardTitle>
                        <CardDescription>
                            The first image is the cover. Drag an image to a new place, or focus it,
                            press Space and use the arrow keys. On a touch screen, use the arrow
                            buttons. Changes here are saved as you make them, apart from the details
                            form.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-5">
                        {/* While the removal dialog is open it owns the message. */}
                        <FormAlert message={pendingRemoval === null ? failure : null} />

                        <SortableList
                            items={items}
                            onChange={gallery.arrange}
                            layout="grid"
                            handle={false}
                            disabled={writing === 'upload' || writing === 'remove'}
                            label="Gallery images"
                            emptyText="No images yet. Add the first ones below."
                            itemLabel={itemLabel}
                            renderItem={(item, index) => (
                                <ImagePreview
                                    src={item.url}
                                    alt={altOf(index)}
                                    fit="contain"
                                    className="cursor-grab active:cursor-grabbing"
                                    onView={() => setViewing(index)}
                                >
                                    {index === 0 ? (
                                        <Tag className="absolute top-1.5 left-1.5 bg-surface-0">
                                            Cover
                                        </Tag>
                                    ) : null}
                                    <span
                                        className="absolute right-1.5 bottom-1.5 rounded-full bg-aq-void/60 px-2 py-0.5 text-xs text-aq-ink tabular-nums"
                                        aria-hidden="true"
                                    >
                                        {index + 1}
                                    </span>
                                </ImagePreview>
                            )}
                            renderOverlay={(item, index) => (
                                <ViewImageButton
                                    label={`View ${itemLabel(item)}`}
                                    onClick={() => setViewing(index)}
                                />
                            )}
                            renderActions={(item) => (
                                <button
                                    type="button"
                                    className="flex size-7 items-center justify-center rounded-sm text-aq-danger-strong transition-colors duration-150 hover:bg-aq-danger/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent disabled:pointer-events-none disabled:opacity-30 motion-reduce:transition-none"
                                    disabled={busy}
                                    aria-label={`Remove ${itemLabel(item)}`}
                                    onClick={() => {
                                        setRemoved(false);
                                        setPendingRemoval(item);
                                    }}
                                >
                                    <Trash2 className="size-3.5" aria-hidden="true" />
                                </button>
                            )}
                        />

                        <div className="flex flex-col gap-3 border-t border-surface-200 pt-5 dark:border-surface-800">
                            {remaining > 0 ? (
                                <ImagesDropzone
                                    label="Add images"
                                    name="images"
                                    hint={`${SIZE_HINT} Room for ${remaining} more. They upload as soon as you choose them.`}
                                    files={NO_FILES}
                                    onFilesChange={onChosen}
                                    maxFiles={remaining}
                                    error={uploadError}
                                    disabled={busy}
                                />
                            ) : (
                                <p className="text-sm text-surface-600 dark:text-surface-300">
                                    The gallery is full. Remove an image to add another.
                                </p>
                            )}
                            {writing === 'upload' ? (
                                <div className="flex items-center gap-3">
                                    <progress
                                        className="h-2 flex-1 accent-aq-accent"
                                        max={100}
                                        value={progress}
                                        aria-label="Upload progress"
                                    />
                                    <span
                                        className="text-sm text-surface-600 tabular-nums dark:text-surface-300"
                                        aria-hidden="true"
                                    >
                                        Uploading… {Math.round(progress)}%
                                    </span>
                                </div>
                            ) : null}
                        </div>
                        <p role="status" className="sr-only">
                            {announcement}
                        </p>
                    </CardContent>
                </Card>
            </section>

            <ImageLightbox
                images={items.map((item, index) => ({ url: item.url, alt: altOf(index) }))}
                title="Gallery"
                index={viewing}
                onIndexChange={setViewing}
            />

            <CrudDialog
                open={pendingRemoval !== null}
                onOpenChange={(open) => {
                    if (!open && writing !== 'remove') {
                        setPendingRemoval(null);
                    }
                }}
                title="Remove image?"
                description="The image is deleted from the gallery for good."
                confirmLabel="Remove"
                confirmVariant="destructive"
                loading={writing === 'remove'}
                // A second write would cancel the one still in flight.
                confirmDisabled={busy && writing !== 'remove'}
                error={pendingRemoval === null ? null : failure}
                finalFocus={removed ? regionRef : undefined}
                onConfirm={confirmRemoval}
            >
                {pendingRemoval ? (
                    <p className="text-sm text-surface-600 dark:text-surface-300">
                        Image {position(pendingRemoval)} of {items.length}
                    </p>
                ) : null}
            </CrudDialog>
        </>
    );
}
