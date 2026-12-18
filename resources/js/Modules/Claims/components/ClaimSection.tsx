/** A white card with the icon, title and line that open every block of the wizard. */
import type { LucideIcon } from 'lucide-react';
import { useId } from 'react';
import { Card, CardContent } from '@/Components/ui/card';
import { cn } from '@/lib/utils';
import ClaimIcon from './ClaimIcon';

interface ClaimSectionProps {
    icon: LucideIcon;
    title: string;
    description?: string;
    /** Beside the title, for example "Optional". */
    badge?: React.ReactNode;
    action?: React.ReactNode;
    /** Take the whole height of a grid row, so neighbours end on one line. */
    fill?: boolean;
    children: React.ReactNode;
}

export default function ClaimSection({
    icon,
    title,
    description,
    badge,
    action,
    fill = false,
    children,
}: ClaimSectionProps) {
    const titleId = useId();

    return (
        <section aria-labelledby={titleId} className={fill ? 'h-full' : undefined}>
            <Card className={fill ? 'h-full' : undefined}>
                <CardContent className={cn('flex flex-col gap-4', fill && 'flex-1')}>
                    <div className="flex items-start gap-3">
                        <ClaimIcon icon={icon} className="mt-0.5 size-6 shrink-0" />
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2
                                    id={titleId}
                                    className="text-lg font-bold text-surface-900 dark:text-surface-0"
                                >
                                    {title}
                                </h2>
                                {badge}
                            </div>
                            {description === undefined ? null : (
                                <p className="text-sm text-surface-600 dark:text-surface-300">
                                    {description}
                                </p>
                            )}
                        </div>
                        {action}
                    </div>
                    {children}
                </CardContent>
            </Card>
        </section>
    );
}
