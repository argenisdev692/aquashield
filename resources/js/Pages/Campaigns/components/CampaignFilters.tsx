import { useEffect, useState } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';

type CampaignFiltersProps = {
    search: string;
    status: string;
    hasFilters: boolean;
    onApply: (patch: { search?: string; status?: string }) => void;
    onClear: () => void;
};

const statusOptions = [
    { label: 'All statuses', value: 'all' },
    { label: 'Draft', value: 'draft' },
    { label: 'Script review', value: 'script_review' },
    { label: 'Script approved', value: 'script_approved' },
    { label: 'Assets generating', value: 'assets_generating' },
    { label: 'Assets review', value: 'assets_review' },
    { label: 'Video pending', value: 'video_generation_pending' },
    { label: 'Video generating', value: 'video_generating' },
    { label: 'Assembly pending', value: 'assembly_pending' },
    { label: 'Assembling', value: 'assembling' },
    { label: 'Completed', value: 'completed' },
    { label: 'Failed', value: 'failed' },
    { label: 'Published', value: 'published' },
    { label: 'Scheduled', value: 'scheduled' },
    { label: 'Suspended', value: 'suspended' },
];

export default function CampaignFilters({
    search,
    status,
    hasFilters,
    onApply,
    onClear,
}: CampaignFiltersProps) {
    const [draftSearch, setDraftSearch] = useState(search);
    const [draftStatus, setDraftStatus] = useState(status);

    /*
     * The server owns the applied filters (back/forward, a reset link). The
     * local drafts follow a new server value, never the other way around.
     */
    useEffect(() => {
        setDraftSearch(search);
    }, [search]);

    useEffect(() => {
        setDraftStatus(status);
    }, [status]);

    return (
        <form
            aria-label="Campaign filters"
            onSubmit={(event) => {
                event.preventDefault();
                onApply({ search: draftSearch });
            }}
            className="flex flex-wrap items-end gap-2"
        >
            <div className="flex min-w-48 flex-1 flex-col gap-1">
                <label
                    htmlFor="campaign-search"
                    className="text-xs font-medium text-surface-600 dark:text-surface-300"
                >
                    Search
                </label>
                <Input
                    id="campaign-search"
                    name="search"
                    value={draftSearch}
                    onChange={(event) => setDraftSearch(event.target.value)}
                    placeholder="Topic or headline…"
                    maxLength={255}
                    className="h-9"
                />
            </div>

            <div className="flex w-52 flex-col gap-1">
                <span className="text-xs font-medium text-surface-600 dark:text-surface-300">
                    Status
                </span>
                <Select
                    items={statusOptions}
                    value={draftStatus === '' ? 'all' : draftStatus}
                    onValueChange={(value) => {
                        const next = value === null || value === 'all' ? '' : value;
                        setDraftStatus(next);
                        onApply({ status: next, search: draftSearch });
                    }}
                >
                    <SelectTrigger className="h-9 w-full" aria-label="Filter campaigns by status">
                        <SelectValue placeholder="All statuses" />
                    </SelectTrigger>
                    <SelectContent>
                        {statusOptions.map((option) => (
                            <SelectItem key={option.value} value={option.value}>
                                {option.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            <Button type="submit" variant="outline" size="header">
                Search
            </Button>

            {hasFilters ? (
                <Button type="button" variant="ghost" size="header" onClick={onClear}>
                    Clear
                </Button>
            ) : null}
        </form>
    );
}
