import { Tag } from '@/Components/ui/tag';
import type { CampaignStatus } from '@/Modules/Campaigns/types';

const inFlightStatuses: ReadonlySet<CampaignStatus> = new Set([
    'script_generating',
    'assets_generating',
    'video_generation_pending',
    'video_generating',
    'assembly_pending',
    'assembling',
]);

const statusVariant = (status: CampaignStatus) => {
    if (status === 'failed') {
        return 'destructive' as const;
    }

    if (status === 'completed' || status === 'published') {
        return 'success' as const;
    }

    if (inFlightStatuses.has(status)) {
        return 'warning' as const;
    }

    return 'outline' as const;
};

/** One status spelling and colour for the list and the Studio. */
export default function CampaignStatusTag({ status }: { status: CampaignStatus }) {
    return <Tag variant={statusVariant(status)}>{status.replaceAll('_', ' ')}</Tag>;
}
