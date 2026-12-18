/**
 * The numbered steps of the wizard. A step already reached is a button back to
 * it; the ones ahead open through Continue, which checks the current step.
 */
import { AlertCircle, Check } from 'lucide-react';
import { cn } from '@/lib/utils';
import { STEPS, type StepId } from '../definitions';

interface ClaimStepperProps {
    current: number;
    /** The furthest step reached so far. */
    reached: number;
    /** Steps holding a field the server refused. */
    failed: ReadonlySet<StepId>;
    onSelect: (index: number) => void;
}

export default function ClaimStepper({ current, reached, failed, onSelect }: ClaimStepperProps) {
    return (
        <nav aria-label="Claim steps">
            <ol className="flex items-start">
                {STEPS.map((step, index) => {
                    const active = index === current;
                    const done = index < reached && !active;
                    const wrong = failed.has(step.id);

                    return (
                        <li key={step.id} className="relative flex flex-1 justify-center">
                            {index === 0 ? null : (
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'absolute top-4 right-[calc(50%+1.25rem)] left-[calc(-50%+1.25rem)] h-0.5 rounded-full',
                                        index <= reached
                                            ? 'bg-aq-accent-deep'
                                            : 'bg-surface-200 dark:bg-surface-700',
                                    )}
                                />
                            )}
                            <button
                                type="button"
                                disabled={index > reached}
                                aria-current={active ? 'step' : undefined}
                                onClick={() => onSelect(index)}
                                className="group flex flex-col items-center gap-1.5 rounded-lg px-1 transition-opacity duration-150 hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus disabled:cursor-default motion-reduce:transition-none"
                            >
                                <span
                                    aria-hidden="true"
                                    className={cn(
                                        'grid size-9 place-items-center rounded-full border text-sm font-bold',
                                        wrong
                                            ? 'border-aq-danger bg-aq-danger/10 text-aq-danger-strong'
                                            : active
                                              ? 'border-aq-accent-deep bg-aq-accent-deep text-surface-0'
                                              : done
                                                ? 'border-aq-action bg-aq-action text-aq-action-ink'
                                                : 'border-surface-300 bg-surface-0 text-surface-600 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-300',
                                    )}
                                >
                                    {wrong ? (
                                        <AlertCircle className="size-4" />
                                    ) : done ? (
                                        <Check className="size-4" />
                                    ) : (
                                        index + 1
                                    )}
                                </span>
                                <span
                                    className={cn(
                                        'text-xs sm:text-sm',
                                        active
                                            ? 'font-bold text-aq-accent-text'
                                            : 'sr-only text-surface-700 sm:not-sr-only dark:text-surface-200',
                                        !active && (done ? 'font-bold' : 'font-medium'),
                                    )}
                                >
                                    {step.label}
                                </span>
                                {wrong ? <span className="sr-only">has errors</span> : null}
                            </button>
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}
