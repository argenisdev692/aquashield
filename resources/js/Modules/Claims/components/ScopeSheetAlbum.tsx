/**
 * One ordered set of photos: upload, arrange and remove. The first photo of the
 * first album is the cover of the PDF, so the order is the user's to set.
 */
import { router } from '@inertiajs/react';
import { CloudUpload, LoaderCircle, X } from 'lucide-react';
import { useId, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FormAlert, SortableList } from '@/Components/Forms';
import { isImageFile } from '@/Components/Forms/useFilePreviews';
import ImageLightbox from '@/Components/ImageLightbox';
import ImagePreview, { PHOTO_GRID, ViewImageButton } from '@/Components/ImagePreview';
import { cn } from '@/lib/utils';
import type { ScopeSheetWrites } from '../hooks/useScopeSheet';

type Photo = Modules.ScopeSheets.Data.ScopeSheetPhotoData;

interface ScopeSheetAlbumProps {
    /** Names the album in its labels, for example "Front of the house". */
    name: string;
    photos: Photo[];
    max: number;
    /** The most files one upload may carry. */
    batch: number;
    /** Where the album is written: POST adds, PUT `/order` arranges, DELETE `/{uuid}` removes. */
    url: string;
    writes: ScopeSheetWrites;
    canEdit: boolean;
}

export default function ScopeSheetAlbum({
    name,
    photos,
    max,
    batch,
    url,
    writes,
    canEdit,
}: ScopeSheetAlbumProps) {
    const inputId = useId();
    const [order, setOrder] = useState<readonly string[] | null>(null);
    const [removing, setRemoving] = useState<string | null>(null);
    const [skipped, setSkipped] = useState<string | null>(null);
    const [dragging, setDragging] = useState(false);
    const [viewing, setViewing] = useState<number | null>(null);

    // The arrangement on its way to the server, or the server's own.
    const arranged =
        order === null
            ? photos
            : order.flatMap((uuid) => photos.find((p) => p.uuid === uuid) ?? []);
    const items = arranged.map((photo) => ({ id: photo.uuid, url: photo.url }));
    const remaining = Math.max(0, max - photos.length);
    const busy = writes.busy !== null;
    const uploading = writes.busy === url;
    const failure = writes.failure?.section === url ? writes.failure.message : null;

    const add = (chosen: File[]): void => {
        const room = Math.min(remaining, batch);
        setSkipped(
            chosen.length > room
                ? `Only ${room} ${room === 1 ? 'photo was' : 'photos were'} added: ${
                      room === remaining ? 'the section is full' : 'add the rest next'
                  }.`
                : null,
        );
        writes.upload(url, url, chosen.slice(0, room));
    };

    const arrange = (next: ReadonlyArray<{ id: string }>): void => {
        const uuids = next.map((item) => item.id);
        const started = writes.run(
            url,
            (options) => router.put(`${url}/order`, { uuids }, options),
            undefined,
            // Saved: the props carry this order. Refused: show the server's.
            () => setOrder(null),
        );

        if (started) {
            setOrder(uuids);
        }
    };

    const viewer = (
        <ImageLightbox
            images={items.map((item, index) => ({ url: item.url, alt: `${name} ${index + 1}` }))}
            title={name}
            index={viewing}
            onIndexChange={setViewing}
            // The links are short-lived: a page left open needs new ones.
            onRetry={() => router.reload()}
        />
    );

    if (!canEdit) {
        return photos.length === 0 ? (
            <p className="text-sm text-surface-600 dark:text-surface-300">No photos.</p>
        ) : (
            <>
                <ul className={PHOTO_GRID} aria-label={name}>
                    {photos.map((photo, index) => (
                        <li key={photo.uuid}>
                            <ImagePreview
                                src={photo.url}
                                alt={`${name} ${index + 1}`}
                                viewLabel={`View ${name} photo ${index + 1}`}
                                onView={() => setViewing(index)}
                            />
                        </li>
                    ))}
                </ul>
                {viewer}
            </>
        );
    }

    return (
        <div className="flex flex-col gap-3">
            <FormAlert message={failure} />
            {items.length === 0 ? null : (
                <SortableList
                    items={items}
                    layout="grid"
                    handle={false}
                    disabled={busy}
                    label={`${name} photos`}
                    itemLabel={(item) =>
                        `${name} photo ${items.findIndex((other) => other.id === item.id) + 1}`
                    }
                    onChange={arrange}
                    renderItem={(item, index) => (
                        <ImagePreview
                            src={item.url}
                            alt={`${name} ${index + 1}`}
                            className="cursor-grab active:cursor-grabbing"
                            onView={() => setViewing(index)}
                        />
                    )}
                    renderOverlay={(_, index) => (
                        <ViewImageButton
                            label={`View ${name} photo ${index + 1}`}
                            onClick={() => setViewing(index)}
                        />
                    )}
                    renderActions={(item, index) => (
                        <button
                            type="button"
                            disabled={busy}
                            aria-label={`Remove ${name} photo ${index + 1}`}
                            className="flex size-7 items-center justify-center rounded-sm text-aq-danger-strong transition-colors duration-150 hover:bg-aq-danger/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus disabled:pointer-events-none disabled:opacity-30 motion-reduce:transition-none"
                            onClick={() => setRemoving(item.id)}
                        >
                            <X className="size-3.5" aria-hidden="true" />
                        </button>
                    )}
                />
            )}

            {remaining === 0 ? (
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    This section is full ({max} of {max}).
                </p>
            ) : (
                <div
                    className={cn(
                        'rounded-xl border-2 border-dashed border-aq-content-line transition-colors duration-150 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-aq-focus hover:border-aq-accent motion-reduce:transition-none',
                        dragging && 'border-aq-accent bg-aq-accent/10',
                    )}
                    // The label and the input below cover keyboard and touch; dropping is a shortcut.
                    onDragOver={(event) => {
                        event.preventDefault();
                        setDragging(true);
                    }}
                    onDragLeave={() => setDragging(false)}
                    onDrop={(event) => {
                        event.preventDefault();
                        setDragging(false);

                        if (!busy) {
                            add(Array.from(event.dataTransfer.files).filter(isImageFile));
                        }
                    }}
                >
                    <input
                        id={inputId}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        multiple={max > 1}
                        disabled={busy}
                        className="sr-only"
                        onChange={(event) => {
                            add(Array.from(event.target.files ?? []));
                            event.target.value = '';
                        }}
                    />
                    <label
                        htmlFor={inputId}
                        className="flex cursor-pointer flex-col items-center gap-1 px-4 py-6 text-center"
                    >
                        {uploading ? (
                            <LoaderCircle
                                className="size-8 animate-spin text-aq-accent-text motion-reduce:animate-none"
                                aria-hidden="true"
                            />
                        ) : (
                            <CloudUpload
                                className="size-8 text-aq-accent-text"
                                aria-hidden="true"
                            />
                        )}
                        <span className="text-sm font-semibold">
                            {uploading ? 'Saving…' : `Add ${name.toLowerCase()} photos`}
                        </span>
                        <span className="text-sm font-semibold text-aq-accent-text">
                            Drag and drop, or browse files
                        </span>
                        <span className="text-xs text-surface-600 dark:text-surface-300">
                            {photos.length} of {max} · JPEG, PNG or WebP
                        </span>
                    </label>
                </div>
            )}
            <p role="status" className={skipped === null ? 'sr-only' : 'text-sm'}>
                {skipped}
            </p>

            <CrudDialog
                open={removing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRemoving(null);
                    }
                }}
                title="Remove photo?"
                description="The photo is deleted from the scope sheet."
                confirmLabel="Remove"
                confirmVariant="destructive"
                confirmDisabled={busy}
                onConfirm={() => {
                    const uuid = removing;
                    setRemoving(null);

                    if (uuid !== null) {
                        writes.run(url, (options) => router.delete(`${url}/${uuid}`, options));
                    }
                }}
            >
                {null}
            </CrudDialog>
            {viewer}
        </div>
    );
}
