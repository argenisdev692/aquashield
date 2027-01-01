/**
 * The account block at the foot of the rail and the drawer. The avatar and name
 * open settings; sign out is its own button, apart from them and always visible,
 * so it needs no menu and works on touch. It asks before ending the session.
 */
import { Link, usePage } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { useState } from 'react';
import CrudDialog from '@/Components/DataTable/CrudDialog';
import { Avatar, AvatarFallback, AvatarImage } from '@/Components/ui/avatar';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/Components/ui/tooltip';
import { useLogout } from '@/lib/auth';
import { isActivePath, SETTINGS_NAV } from '@/lib/navigation';
import { cn } from '@/lib/utils';

interface SidebarAccountFooterProps {
    /** Collapsed rail mode: the avatar and the sign-out button stack. */
    collapsed?: boolean;
}

const initialsOf = (name: string): string =>
    name
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('') || 'AS';

export default function SidebarAccountFooter({ collapsed = false }: SidebarAccountFooterProps) {
    const page = usePage();
    const user = page.props.user ?? null;
    const logout = useLogout();
    const [confirming, setConfirming] = useState(false);

    if (user === null) {
        return null;
    }

    // The rail has no Settings row, so this block says when that page is open.
    const onSettings = isActivePath(page.url.split('?')[0] ?? '', SETTINGS_NAV.href);

    const account = (
        <Link
            href={SETTINGS_NAV.href}
            aria-label={collapsed ? `Account settings for ${user.name}` : undefined}
            aria-current={onSettings ? 'page' : undefined}
            data-active={onSettings || undefined}
            className={cn(
                'aq-rail-item rounded-lg transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none',
                collapsed
                    ? 'grid size-11 place-items-center'
                    : 'flex min-w-0 flex-1 items-center gap-2.5 p-1',
            )}
        >
            <Avatar className="size-9 shrink-0">
                {user.profile_photo_url ? (
                    <AvatarImage src={user.profile_photo_url} alt="" className="object-cover" />
                ) : null}
                <AvatarFallback className="bg-aq-accent/15 text-xs font-semibold text-aq-action dark:text-surface-0">
                    {initialsOf(user.name)}
                </AvatarFallback>
            </Avatar>

            {!collapsed && (
                <span className="min-w-0 flex-1">
                    <span
                        className="block truncate text-[13px] leading-tight font-medium text-surface-900 dark:text-surface-0"
                        title={user.name}
                    >
                        {user.name}
                    </span>
                    <span
                        className="mt-0.5 block truncate text-xs leading-tight text-surface-600 dark:text-surface-300"
                        title={user.email}
                    >
                        {user.email}
                    </span>
                </span>
            )}
        </Link>
    );

    return (
        <div className={collapsed ? 'flex flex-col items-center gap-2' : 'flex items-center gap-1'}>
            {collapsed ? (
                <Tooltip>
                    <TooltipTrigger render={account} />
                    <TooltipContent side="right">Account settings</TooltipContent>
                </Tooltip>
            ) : (
                account
            )}

            <Tooltip>
                <TooltipTrigger
                    render={
                        <button
                            type="button"
                            aria-label="Sign out"
                            onClick={() => setConfirming(true)}
                            className="aq-rail-item grid size-9 shrink-0 place-items-center rounded-lg text-surface-500 transition-colors duration-150 hover:text-surface-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-300 dark:hover:text-surface-0"
                        >
                            <LogOut className="size-4" aria-hidden="true" />
                        </button>
                    }
                />
                <TooltipContent side={collapsed ? 'right' : 'top'}>Sign out</TooltipContent>
            </Tooltip>

            <CrudDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Sign out?"
                description="This ends your session on this device."
                confirmLabel="Sign out"
                onConfirm={() => {
                    // The closing dialog can still take a second click: post once.
                    if (confirming) {
                        setConfirming(false);
                        logout();
                    }
                }}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    You will need to sign in again to continue.
                </p>
            </CrudDialog>
        </div>
    );
}
