/**
 * One place on the claim (a person or a company): who holds it now, with
 * Choose / Change / Remove. The same shape as the property's people list.
 */
import { Button } from '@/Components/ui/button';
import { Tag } from '@/Components/ui/tag';
import { OUTLINE_ACCENT } from '../definitions';

interface ChoiceRowProps {
    title: string;
    required?: boolean;
    /** The chosen name, or null while the place is empty. */
    name: string | null;
    detail?: string;
    isNew?: boolean;
    error?: string;
    /** The error summary sends focus to the button carrying this name. */
    field: string;
    onChoose: () => void;
    onRemove?: () => void;
}

export default function ChoiceRow({
    title,
    required = false,
    name,
    detail,
    isNew = false,
    error,
    field,
    onChoose,
    onRemove,
}: ChoiceRowProps) {
    const place = title.toLowerCase();

    return (
        <div
            role="group"
            aria-label={title}
            className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-aq-content-line p-4"
        >
            <div className="min-w-0">
                <p className="text-xs font-semibold text-surface-600 dark:text-surface-300">
                    {title}
                    {required ? <span className="text-aq-danger-strong"> *</span> : ' (optional)'}
                </p>
                <p className="flex flex-wrap items-center gap-2 text-sm font-semibold wrap-anywhere text-surface-900 dark:text-surface-0">
                    {name ?? 'Nobody yet'}
                    {isNew ? <Tag variant="success">New</Tag> : null}
                </p>
                {detail === undefined || detail === '' ? null : (
                    <p className="text-xs wrap-anywhere text-surface-600 dark:text-surface-300">
                        {detail}
                    </p>
                )}
            </div>
            <div className="flex gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className={OUTLINE_ACCENT}
                    data-field={field}
                    aria-label={`${name === null ? 'Choose' : 'Change'} ${place}`}
                    onClick={onChoose}
                >
                    {name === null ? 'Choose' : 'Change'}
                </Button>
                {name === null || onRemove === undefined ? null : (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        aria-label={`Remove ${place}`}
                        onClick={(event) => {
                            // This button leaves: land on the one that fills the place again.
                            event.currentTarget.parentElement?.querySelector('button')?.focus();
                            onRemove();
                        }}
                    >
                        Remove
                    </Button>
                )}
            </div>
            {error === undefined ? null : (
                <p role="alert" className="w-full text-sm text-aq-danger-strong">
                    {error}
                </p>
            )}
        </div>
    );
}
