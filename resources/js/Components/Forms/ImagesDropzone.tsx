/**
 * ImagesDropzone — multi-image input with previews, reorder and removal.
 *
 * The previews are a `SortableList` (drag with mouse, pen or touch, or the
 * keyboard, plus earlier/later buttons), so every input method reorders the
 * same way here and in the gallery editor. The preview URLs come from
 * `useFilePreviews`: one per file identity, revoked on remove/unmount, reused
 * across reorders. They are `blob:` URLs, so the CSP `img-src` must allow
 * `blob:` (`config/security.php`). Each preview opens large, before upload.
 */
import { useId, useState } from 'react';
import { Image as ImageIcon, X } from 'lucide-react';
import FieldShell from './FieldShell';
import SortableList from './SortableList';
import ImageLightbox from '@/Components/ImageLightbox';
import ImagePreview, { ViewImageButton } from '@/Components/ImagePreview';
import { Input } from '@/Components/ui/input';
import { isImageFile, useFilePreviews } from './useFilePreviews';

interface ImagesDropzoneProps {
    label: string;
    name: string;
    files: File[];
    onFilesChange: (files: File[]) => void;
    onBlur?: () => void;
    error?: string;
    hint?: string;
    required?: boolean;
    disabled?: boolean;
    maxFiles?: number;
}

export default function ImagesDropzone({
    label,
    name,
    files,
    onFilesChange,
    onBlur,
    error,
    hint,
    required = false,
    disabled = false,
    maxFiles,
}: ImagesDropzoneProps) {
    const uid = useId();
    const id = `${name.replace(/[^a-zA-Z0-9_-]/g, '-')}-${uid}`;
    const previews = useFilePreviews(files);
    const [viewing, setViewing] = useState<number | null>(null);
    const items = previews.map((preview) => ({
        id: preview.url,
        file: preview.file,
        url: preview.url,
    }));

    const full = maxFiles !== undefined && files.length >= maxFiles;

    return (
        <>
            <FieldShell
                id={id}
                label={label}
                name={name}
                error={error}
                hint={hint}
                required={required}
            >
                {({ describedBy, invalid }) => (
                    <div className="flex flex-col gap-3">
                        <div className="rounded-lg border-2 border-dashed border-surface-300 p-3 text-center transition-colors hover:border-aq-accent focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-aq-focus dark:border-surface-700">
                            <Input
                                id={id}
                                name={name}
                                type="file"
                                accept="image/*"
                                multiple
                                onChange={(event) => {
                                    const selected = Array.from(event.target.files ?? []).filter(
                                        isImageFile,
                                    );
                                    const signature = (file: File): string =>
                                        `${file.name}|${file.size}|${file.lastModified}`;
                                    const existing = new Set(files.map(signature));
                                    const additions = selected.filter((file) => {
                                        const key = signature(file);

                                        if (existing.has(key)) {
                                            return false;
                                        }

                                        existing.add(key);

                                        return true;
                                    });
                                    const remaining =
                                        maxFiles !== undefined
                                            ? Math.max(0, maxFiles - files.length)
                                            : additions.length;

                                    onFilesChange([...files, ...additions.slice(0, remaining)]);
                                    event.target.value = '';
                                }}
                                onBlur={onBlur}
                                disabled={disabled || full}
                                aria-describedby={describedBy}
                                aria-invalid={invalid || undefined}
                                className="sr-only"
                            />
                            <label
                                htmlFor={id}
                                className="flex cursor-pointer flex-col items-center gap-2"
                            >
                                <ImageIcon className="h-6 w-6" aria-hidden="true" />
                                <p className="text-xs font-medium text-aq-ink-soft">
                                    {full ? 'Maximum images reached' : 'Add images'}
                                </p>
                            </label>
                        </div>

                        {items.length > 0 && (
                            <SortableList
                                items={items}
                                layout="grid"
                                handle={false}
                                disabled={disabled}
                                label={`${label} images`}
                                itemLabel={(item) => item.file.name}
                                onChange={(next) =>
                                    // A file the previews skipped (not an image) keeps its place at the end.
                                    onFilesChange([
                                        ...next.map((item) => item.file),
                                        ...files.filter(
                                            (file) => !items.some((item) => item.file === file),
                                        ),
                                    ])
                                }
                                renderItem={(item, index) => (
                                    <ImagePreview
                                        src={item.url}
                                        alt={`Preview ${index + 1}`}
                                        fit="contain"
                                        className="cursor-grab active:cursor-grabbing"
                                        onView={() => setViewing(index)}
                                    >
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
                                        label={`View ${item.file.name}`}
                                        onClick={() => setViewing(index)}
                                    />
                                )}
                                renderActions={(item) => (
                                    <button
                                        type="button"
                                        disabled={disabled}
                                        aria-label={`Remove ${item.file.name}`}
                                        className="flex size-7 items-center justify-center rounded-sm text-aq-danger-strong transition-colors duration-150 hover:bg-aq-danger/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent disabled:pointer-events-none disabled:opacity-30 motion-reduce:transition-none"
                                        onClick={() =>
                                            onFilesChange(
                                                files.filter((file) => file !== item.file),
                                            )
                                        }
                                    >
                                        <X className="size-3.5" aria-hidden="true" />
                                    </button>
                                )}
                            />
                        )}
                    </div>
                )}
            </FieldShell>
            <ImageLightbox
                images={items.map((item) => ({ url: item.url, alt: item.file.name }))}
                title={label}
                index={viewing}
                onIndexChange={setViewing}
            />
        </>
    );
}
