import { Tag } from '@/Components/ui/tag';
import { isStatus, STATUS_LABELS, type EstimateStatus } from '../definitions';

const VARIANTS: Record<EstimateStatus, 'default' | 'success' | 'warning' | 'destructive'> = {
    draft: 'default',
    sent: 'warning',
    approved: 'success',
    rejected: 'destructive',
};

/** The status as a word; the colour only repeats it. */
export default function EstimateStatusTag({ status }: { status: string }) {
    return (
        <Tag
            variant={isStatus(status) ? VARIANTS[status] : 'default'}
            className="tracking-normal normal-case"
        >
            {isStatus(status) ? STATUS_LABELS[status] : status}
        </Tag>
    );
}
