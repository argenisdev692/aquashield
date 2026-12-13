/**
 * The fields of one version of a W-9, read only. The taxpayer number is the
 * masked one the server sends; the whole number is never on a screen.
 */
import NotSet from '@/Components/NotSet';
import {
    TAX_CLASSIFICATION_LABEL,
    TIN_TYPE_LABEL,
    W9_FIELD_LABEL,
    type W9Form,
} from '../definitions';

function Detail({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                {label}
            </dt>
            <dd className="mt-1 text-sm break-words whitespace-pre-wrap text-surface-900 dark:text-surface-0">
                {children}
            </dd>
        </div>
    );
}

const filled = (value: string | null): string | null =>
    value === null || value.trim() === '' ? null : value;

function classificationOf(form: W9Form): string | null {
    if (form.tax_classification === null) {
        return null;
    }

    const label = TAX_CLASSIFICATION_LABEL[form.tax_classification];

    if (form.tax_classification === 'llc' && form.llc_classification !== null) {
        return `${label} (${form.llc_classification})`;
    }

    if (form.tax_classification === 'other' && filled(form.other_classification) !== null) {
        return `${label}: ${form.other_classification}`;
    }

    return label;
}

function addressOf(form: W9Form): string | null {
    const place = [form.city, [form.state, form.zip_code].filter(Boolean).join(' ')]
        .filter((part) => part !== null && part !== '')
        .join(', ');
    const lines = [form.address, form.address_2, place].filter(
        (line): line is string => line !== null && line !== '',
    );

    return lines.length === 0 ? null : lines.join('\n');
}

export default function W9Summary({ form }: { form: W9Form }) {
    return (
        <dl className="grid gap-5 sm:grid-cols-2">
            <Detail label={W9_FIELD_LABEL.name}>{filled(form.name) ?? <NotSet />}</Detail>
            <Detail label={W9_FIELD_LABEL.business_name}>
                {filled(form.business_name) ?? <NotSet />}
            </Detail>
            <Detail label={W9_FIELD_LABEL.tax_classification}>
                {classificationOf(form) ?? <NotSet />}
            </Detail>
            <Detail label={W9_FIELD_LABEL.has_foreign_partners}>
                {form.has_foreign_partners ? 'Yes' : 'No'}
            </Detail>
            <Detail label={W9_FIELD_LABEL.address} wide>
                {addressOf(form) ?? <NotSet />}
            </Detail>
            <Detail label={W9_FIELD_LABEL.exempt_payee_code}>
                {filled(form.exempt_payee_code) ?? <NotSet />}
            </Detail>
            <Detail label={W9_FIELD_LABEL.fatca_code}>
                {filled(form.fatca_code) ?? <NotSet />}
            </Detail>
            <Detail label={W9_FIELD_LABEL.requester_name_address} wide>
                {filled(form.requester_name_address) ?? <NotSet />}
            </Detail>
            <Detail label={W9_FIELD_LABEL.account_numbers} wide>
                {filled(form.account_numbers) ?? <NotSet />}
            </Detail>
            <Detail label={W9_FIELD_LABEL.tin}>
                {form.masked_tin === null ? (
                    <NotSet />
                ) : (
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="font-mono tabular-nums">{form.masked_tin}</span>
                        {form.tin_type === null ? null : (
                            <span className="text-surface-600 dark:text-surface-300">
                                {TIN_TYPE_LABEL[form.tin_type]}
                            </span>
                        )}
                    </span>
                )}
            </Detail>
            <Detail label={W9_FIELD_LABEL.backup_withholding}>
                {form.backup_withholding ? 'Yes' : 'No'}
            </Detail>
        </dl>
    );
}
