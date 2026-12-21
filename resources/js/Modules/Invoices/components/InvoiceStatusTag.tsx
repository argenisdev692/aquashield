import { Tag } from '@/Components/ui/tag';
import { isStatus, STATUS_LABELS, type InvoiceStatus } from '../definitions';

const VARIANTS: Record<InvoiceStatus, 'default' | 'success' | 'warning' | 'destructive'> = {
    draft: 'default',
    sent: 'warning',
    paid: 'success',
    cancelled: 'destructive',
};

/** The status as a word; the colour only repeats it. */
export default function InvoiceStatusTag({ status }: { status: string }) {
    return (
        <Tag
            variant={isStatus(status) ? VARIANTS[status] : 'default'}
            className="tracking-normal normal-case"
        >
            {isStatus(status) ? STATUS_LABELS[status] : status}
        </Tag>
    );
}
