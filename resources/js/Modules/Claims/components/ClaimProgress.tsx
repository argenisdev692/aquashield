/**
 * The path of a claim from agreement to closing. The agreement, the scope sheet,
 * the estimate and the invoice are recorded today; the later stages show their
 * name until their modules exist.
 */
import {
    Check,
    CheckCheck,
    Clock,
    CreditCard,
    FileText,
    ReceiptText,
    Ruler,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { formatDateTime } from '@/lib/date';
import { cn } from '@/lib/utils';
import { ICON_STROKE } from '../definitions';
import ClaimSection from './ClaimSection';

interface Stage {
    label: string;
    icon: LucideIcon;
    /** What is known about the stage, or nothing while it is not tracked. */
    note?: string;
    done?: boolean;
}

const estimateNote = (count: number | null, approved: boolean): string => {
    if (count === null) {
        return 'Not available';
    }

    if (approved) {
        return 'Approved';
    }

    return count === 0 ? 'Pending' : 'In progress';
};

const invoiceNote = (count: number | null, issued: boolean): string => {
    if (count === null) {
        return 'Not available';
    }

    if (issued) {
        return 'Issued';
    }

    return count === 0 ? 'Pending' : 'In progress';
};

export default function ClaimProgress({
    agreementReady,
    scopeSheetRegisteredAt = null,
    estimateCount = null,
    estimateApproved = false,
    invoiceCount = null,
    invoiceIssued = false,
}: {
    agreementReady: boolean;
    scopeSheetRegisteredAt?: string | null;
    /** Null when this person may not see the claim's estimates. */
    estimateCount?: number | null;
    estimateApproved?: boolean;
    /** Null when this person may not see the claim's invoices. */
    invoiceCount?: number | null;
    invoiceIssued?: boolean;
}) {
    const stages: Stage[] = [
        {
            label: 'Claim agreement',
            icon: FileText,
            note: agreementReady ? 'Ready' : 'Pending',
            done: agreementReady,
        },
        {
            label: 'Scope sheet',
            icon: Ruler,
            note:
                scopeSheetRegisteredAt === null
                    ? undefined
                    : formatDateTime(scopeSheetRegisteredAt),
            done: scopeSheetRegisteredAt !== null,
        },
        {
            label: 'Estimate',
            icon: ReceiptText,
            note: estimateNote(estimateCount, estimateApproved),
            done: estimateApproved,
        },
        {
            label: 'Invoice',
            icon: FileText,
            note: invoiceNote(invoiceCount, invoiceIssued),
            done: invoiceIssued,
        },
        { label: 'Payment', icon: CreditCard },
        { label: 'Work in progress', icon: Wrench },
        { label: 'Claim closed', icon: CheckCheck },
    ];

    return (
        <ClaimSection icon={Clock} title="Claim progress">
            <ol className="flex gap-2 overflow-x-auto pb-1">
                {stages.map((stage, index) => (
                    <li
                        key={stage.label}
                        className="relative flex min-w-28 flex-1 flex-col items-center gap-1 text-center"
                    >
                        {index === 0 ? null : (
                            <span
                                aria-hidden="true"
                                className={cn(
                                    'absolute top-4 right-[calc(50%+1.25rem)] left-[calc(-50%+1.25rem)] h-0.5 rounded-full',
                                    stages[index - 1]?.done
                                        ? 'bg-aq-accent-deep'
                                        : 'bg-surface-200 dark:bg-surface-700',
                                )}
                            />
                        )}
                        <span
                            aria-hidden="true"
                            className={cn(
                                'grid size-9 place-items-center rounded-full border',
                                stage.done
                                    ? 'border-aq-action bg-aq-action text-aq-action-ink'
                                    : 'border-surface-300 text-surface-900 dark:border-surface-700 dark:text-surface-0',
                                !stage.done &&
                                    stage.note !== undefined &&
                                    'border-2 border-aq-accent-text text-aq-accent-text ring-3 ring-aq-accent/30 dark:border-aq-accent-text dark:text-aq-accent-text',
                            )}
                        >
                            {stage.done ? (
                                <Check className="size-4" strokeWidth={ICON_STROKE} />
                            ) : (
                                <stage.icon className="size-4" strokeWidth={ICON_STROKE} />
                            )}
                        </span>
                        <span className="text-sm font-semibold text-surface-900 dark:text-surface-0">
                            {stage.label}
                        </span>
                        <span className="text-xs text-surface-600 dark:text-surface-300">
                            {stage.note ?? 'Coming soon'}
                        </span>
                    </li>
                ))}
            </ol>
        </ClaimSection>
    );
}
