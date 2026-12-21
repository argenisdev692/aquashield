/**
 * The lines of an estimate: add by hand or from the price list, reorder with
 * buttons, remove. Field names are the server's (`items.0.quantity`), so a 422
 * lands on its own input.
 */
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { CheckboxField, FilterSelectField, TextareaField, TextField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { money, moneyFromCents } from '../definitions';
import { searchEstimateProducts } from '../hooks/estimateRequests';
import { blankLine, MAX_ITEMS, productLine, type EstimateLine } from '../schemas/estimate';
import { lineAmount } from '../schemas/totals';

interface EstimateLinesProps {
    lines: EstimateLine[];
    onChange: (lines: EstimateLine[]) => void;
    errorFor: (path: string) => string | undefined;
    disabled: boolean;
}

type TextKey = 'section' | 'name' | 'unit' | 'quantity' | 'unit_price' | 'depreciation';

let lineSequence = 0;

/** A row key for a line that has no server uuid yet. Called from event handlers only. */
const nextKey = (): string => `new-${(lineSequence += 1)}`;

export default function EstimateLines({ lines, onChange, errorFor, disabled }: EstimateLinesProps) {
    // The price list entries of the searches, to copy the chosen one.
    const [products] = useState(
        () => new Map<string, Modules.Estimates.Data.EstimateProductOptionData>(),
    );
    // Adding and removing move focus once the new rows are in the page.
    const focusTarget = useRef<string | null>(null);
    const addRef = useRef<HTMLButtonElement>(null);
    const [announcement, setAnnouncement] = useState('');
    const full = lines.length >= MAX_ITEMS;

    useEffect(() => {
        const target = focusTarget.current;

        if (target === null) {
            return;
        }

        focusTarget.current = null;

        if (target === '') {
            addRef.current?.focus();

            return;
        }

        document.querySelector<HTMLElement>(`[name="${CSS.escape(target)}"]`)?.focus();
    }, [lines]);

    const searchProducts = async (query: string, signal: AbortSignal) => {
        const found = await searchEstimateProducts(query, signal);

        for (const product of found) {
            products.set(product.uuid, product);
        }

        return found.map((product) => ({
            value: product.uuid,
            label:
                product.price === null ? product.name : `${product.name} · ${money(product.price)}`,
        }));
    };

    const add = (line: EstimateLine, focusField: 'name' | 'quantity'): void => {
        focusTarget.current = `items.${lines.length}.${focusField}`;
        setAnnouncement(`Line ${lines.length + 1} added.`);
        onChange([...lines, line]);
    };

    const lastSection = lines.at(-1)?.section ?? '';

    const update = (index: number, patch: Partial<EstimateLine>): void => {
        onChange(lines.map((line, at) => (at === index ? { ...line, ...patch } : line)));
    };

    const move = (index: number, by: -1 | 1): void => {
        const next = [...lines];
        const [line] = next.splice(index, 1);
        const at = index + by;
        next.splice(at, 0, line);
        // The button that was pressed may be disabled in its new place (first or last
        // line): keep focus on the moved line, on the control that still works.
        const direction =
            by === -1 ? (at > 0 ? 'up' : 'down') : at < next.length - 1 ? 'down' : 'up';
        focusTarget.current = `items.${at}.move-${direction}`;
        setAnnouncement(`Line moved to position ${at + 1}.`);
        onChange(next);
    };

    const remove = (index: number): void => {
        const rest = lines.filter((_, at) => at !== index);
        focusTarget.current =
            rest.length === 0 ? '' : `items.${Math.min(index, rest.length - 1)}.name`;
        setAnnouncement(`Line ${index + 1} removed.`);
        onChange(rest);
    };

    return (
        <div className="flex flex-col gap-4">
            <p role="status" className="sr-only">
                {announcement}
            </p>

            {lines.length === 0 ? (
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    No lines yet. A draft can be saved without them, but not sent.
                </p>
            ) : (
                <ol className="flex flex-col gap-3">
                    {lines.map((line, index) => {
                        const field = (key: TextKey, label: string) => ({
                            name: `items.${index}.${key}`,
                            label,
                            value: line[key],
                            error: errorFor(`items.${index}.${key}`),
                            disabled,
                            onChange: (value: string) => update(index, { [key]: value }),
                        });

                        return (
                            <li
                                key={line.key}
                                className="rounded-xl border border-aq-content-line p-3"
                            >
                                <fieldset className="flex min-w-0 flex-col gap-3">
                                    <legend className="sr-only">Line {index + 1}</legend>
                                    <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                                        <TextField
                                            {...field('section', 'Section')}
                                            maxLength={100}
                                        />
                                        <TextField
                                            {...field('name', 'Item')}
                                            required
                                            maxLength={255}
                                        />
                                    </div>
                                    <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                                        <TextField
                                            {...field('quantity', 'Quantity')}
                                            inputMode="decimal"
                                            required
                                        />
                                        <TextField
                                            {...field('unit', 'Unit')}
                                            required
                                            maxLength={20}
                                        />
                                        <TextField
                                            {...field('unit_price', 'Unit price')}
                                            inputMode="decimal"
                                            required
                                        />
                                        <TextField
                                            {...field('depreciation', 'Depreciation')}
                                            inputMode="decimal"
                                        />
                                    </div>
                                    <TextareaField
                                        name={`items.${index}.description`}
                                        label="Description"
                                        value={line.description}
                                        error={errorFor(`items.${index}.description`)}
                                        disabled={disabled}
                                        onChange={(value) => update(index, { description: value })}
                                        rows={2}
                                        maxLength={2000}
                                    />
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <CheckboxField
                                            name={`items.${index}.taxable`}
                                            label="Taxable"
                                            checked={line.taxable}
                                            disabled={disabled}
                                            onChange={(checked) =>
                                                update(index, { taxable: checked })
                                            }
                                        />
                                        <div className="flex items-center gap-1">
                                            <span className="me-2 text-sm font-semibold tabular-nums">
                                                <span className="sr-only">Line amount </span>
                                                {moneyFromCents(lineAmount(line))}
                                            </span>
                                            <Button
                                                type="button"
                                                name={`items.${index}.move-up`}
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Move line ${index + 1} up`}
                                                disabled={disabled || index === 0}
                                                onClick={() => move(index, -1)}
                                            >
                                                <ArrowUp aria-hidden="true" />
                                            </Button>
                                            <Button
                                                type="button"
                                                name={`items.${index}.move-down`}
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Move line ${index + 1} down`}
                                                disabled={disabled || index === lines.length - 1}
                                                onClick={() => move(index, 1)}
                                            >
                                                <ArrowDown aria-hidden="true" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Remove line ${index + 1}`}
                                                disabled={disabled}
                                                onClick={() => remove(index)}
                                            >
                                                <Trash2
                                                    className="text-aq-danger-strong"
                                                    aria-hidden="true"
                                                />
                                            </Button>
                                        </div>
                                    </div>
                                </fieldset>
                            </li>
                        );
                    })}
                </ol>
            )}

            <div className="flex flex-wrap items-end gap-3">
                <div className="w-full sm:w-80">
                    <FilterSelectField
                        name="price_list"
                        label="Add from the price list"
                        value={null}
                        disabled={disabled || full}
                        clearable={false}
                        fetcher={searchProducts}
                        placeholder="Search products…"
                        emptyText="No products found."
                        onChange={(value) => {
                            const product = products.get(String(value));

                            if (product !== undefined) {
                                add(productLine(nextKey(), product, lastSection), 'quantity');
                            }
                        }}
                    />
                </div>
                <Button
                    ref={addRef}
                    type="button"
                    variant="outline"
                    disabled={disabled || full}
                    onClick={() => add(blankLine(nextKey(), lastSection), 'name')}
                >
                    <Plus className="size-4" aria-hidden="true" />
                    Add blank line
                </Button>
                {full ? (
                    <p className="text-sm text-surface-600 dark:text-surface-300">
                        An estimate holds up to {MAX_ITEMS} lines.
                    </p>
                ) : null}
            </div>
        </div>
    );
}
