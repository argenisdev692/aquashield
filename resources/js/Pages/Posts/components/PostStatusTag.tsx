import { Tag } from '@/Components/ui/tag';
import { cn } from '@/lib/utils';
import { isPostStatus, postStatusLabel, type PostStatus } from '@/Modules/Post/schemas/post';

interface PostStatusTagProps {
    status: string;
    deleted?: boolean;
    className?: string;
}

const statusVariant = (status: PostStatus): 'success' | 'warning' | 'outline' => {
    if (status === 'published') {
        return 'success';
    }

    if (status === 'scheduled') {
        return 'warning';
    }

    return 'outline';
};

export default function PostStatusTag({ status, deleted = false, className }: PostStatusTagProps) {
    if (deleted) {
        return (
            <Tag variant="destructive" className={cn(className)}>
                Deleted
            </Tag>
        );
    }

    /*
     * A value outside the enum is shown as itself, never as "Draft": a wrong
     * lifecycle badge is worse than a raw value, and the DTO types `status` as
     * a string even though the column is a three-value enum.
     */
    if (!isPostStatus(status)) {
        return (
            <Tag variant="outline" className={cn(className)}>
                {status}
            </Tag>
        );
    }

    return (
        <Tag variant={statusVariant(status)} className={cn(className)}>
            {postStatusLabel(status)}
        </Tag>
    );
}
