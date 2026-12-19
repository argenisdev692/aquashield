/**
 * AppSidebar — primary navigation rail + mobile drawer.
 *
 * The rail is a plain `<aside>`, never a drawer: the drawer is only for the
 * breakpoint where a 256px column would eat the content. Collapse is
 * user-controlled and persisted (`aq:nav:collapsed`), and width is the only
 * thing that animates, CSS-only.
 *
 * Layout follows the reference sidebar: branding and the collapse control share
 * the top 64px row, destinations own the scrollable middle and the account block
 * closes the rail. Settings opens from that block, so it has no row of its own.
 *
 * The rail and the drawer are dark in both themes, with water at the foot and no
 * dividing lines: royal blue in the light theme, navy → petrol in the dark one.
 * See `.aq-rail` in globals.css.
 *
 * Collapsed state follows the hover-reveal rail pattern: the mark is the
 * default face of the expand control, and on hover or keyboard focus it swaps
 * to the open-panel arrow. The control is still a real button with an
 * accessible name, `aria-expanded` and `aria-controls`, so the hover is
 * enhancement rather than the only affordance.
 */
import { useEffect, useId, useRef, type Ref } from 'react';
import { usePage } from '@inertiajs/react';
import { PanelLeftClose, PanelLeftOpen } from 'lucide-react';
import BrandLockup from '@/Components/BrandLockup';
import BrandMark from '@/Components/BrandMark';
import SidebarAccountFooter from '@/Components/SidebarAccountFooter';
import SidebarNav from '@/Components/SidebarNav';
import SidebarWater from '@/Components/SidebarWater';
import { Sheet, SheetContent, SheetTitle } from '@/Components/ui/sheet';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/Components/ui/tooltip';
import { CONTACT_INBOX_PATH, groupedPrimaryNav } from '@/lib/navigation';
import { keepRailScroll, useSidebar } from '@/lib/theme';
import { cn } from '@/lib/utils';
import { useUnreadContacts } from '@/Modules/ContactSupport/hooks/useUnreadContacts';

interface AppSidebarProps {
    /** Whether the mobile drawer is open. Owns the header trigger in the shell. */
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Current route path, used for the active row. */
    currentPath: string;
    /** Stable id the header trigger points at with `aria-controls`. */
    panelId: string;
}

/**
 * The top collapse/expand control.
 *
 * Expanded: a small panel icon beside the brand. Collapsed: the mark itself is
 * the button, and hovering or focusing it swaps the mark for the open-panel
 * arrow — the pattern popularised by icon rails (and the one the reference
 * screenshot points at). It keeps the 64px header to one row instead of
 * stacking an arrow under the logo.
 *
 * The swap is CSS-only (`group-hover` / `group-focus-visible`). The button keeps
 * its accessible name and state at all times, so a screen reader never depends
 * on the hover. Touch users do not get this rail at all — the mobile drawer is
 * always expanded — so no hover-only affordance is required there.
 */
function CollapseControl({
    collapsed,
    onToggle,
    controlsId,
    ref,
}: {
    collapsed: boolean;
    onToggle: () => void;
    controlsId: string;
    ref: Ref<HTMLButtonElement>;
}) {
    if (collapsed) {
        return (
            <button
                ref={ref}
                type="button"
                onClick={onToggle}
                aria-label="Expand navigation"
                aria-expanded={false}
                aria-controls={controlsId}
                className="aq-rail-item group relative grid size-10 place-items-center rounded-lg text-surface-500 transition-colors duration-150 hover:text-surface-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-300 dark:hover:text-surface-0"
            >
                <BrandMark
                    compact
                    className="absolute inset-0 m-auto transition-opacity duration-150 group-hover:opacity-0 group-focus-visible:opacity-0 motion-reduce:transition-none"
                />

                <PanelLeftOpen
                    className="absolute inset-0 m-auto size-4 opacity-0 transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100 motion-reduce:transition-none"
                    aria-hidden="true"
                />
            </button>
        );
    }

    const label = 'Collapse navigation';

    const button = (
        <button
            ref={ref}
            type="button"
            onClick={onToggle}
            aria-label={label}
            aria-expanded={true}
            aria-controls={controlsId}
            className="aq-rail-item grid size-8 shrink-0 place-items-center rounded-lg text-surface-500 transition-colors duration-150 hover:text-surface-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-300 dark:hover:text-surface-0"
        >
            <PanelLeftClose className="size-4 shrink-0" aria-hidden="true" />
        </button>
    );

    return (
        <Tooltip>
            <TooltipTrigger render={button} />
            <TooltipContent side="bottom">{label}</TooltipContent>
        </Tooltip>
    );
}

export default function AppSidebar({ open, onOpenChange, currentPath, panelId }: AppSidebarProps) {
    const page = usePage();
    const { collapsed, setCollapsed, isDesktop } = useSidebar();
    const railId = useId();

    const groups = groupedPrimaryNav(page.props.authPermissions ?? [], {
        manageStaff: page.props.canManageStaff === true,
        manageAccess: page.props.canManageAccess === true,
    });

    const { count: unreadContacts } = useUnreadContacts();
    const badges = { [CONTACT_INBOX_PATH]: unreadContacts };

    const closeDrawer = (): void => {
        if (!isDesktop) {
            onOpenChange(false);
        }
    };

    /*
     * The drawer state lives in the shell. Crossing to the desktop breakpoint
     * while it is open would leave a modal sheet over the rail, and the
     * drawer's own `closeDrawer` no longer fires there.
     */
    useEffect(() => {
        onOpenChange(false);
    }, [currentPath, isDesktop, onOpenChange]);

    /*
     * The two states render different buttons, so the pressed one is gone after
     * the toggle and focus would fall to `<body>`. Only a toggle made here moves
     * focus; a change arriving from another tab must not steal it.
     */
    const toggleRef = useRef<HTMLButtonElement>(null);
    const restoreFocus = useRef(false);

    useEffect(() => {
        if (restoreFocus.current) {
            restoreFocus.current = false;
            toggleRef.current?.focus();
        }
    }, [collapsed]);

    const toggleCollapsed = (): void => {
        restoreFocus.current = true;
        setCollapsed(!collapsed);
    };

    return (
        <>
            <aside
                id={railId}
                className={cn(
                    'aq-rail dark sticky top-0 isolate hidden h-dvh shrink-0 flex-col shadow-(--aq-shadow-rail) transition-[width] duration-200 ease-out motion-reduce:transition-none lg:flex',
                    collapsed ? 'w-18' : 'w-64',
                )}
                aria-label="Main navigation"
            >
                <div
                    className={cn(
                        'flex h-16 shrink-0 items-center',
                        collapsed ? 'justify-center px-2' : 'gap-2 px-3',
                    )}
                >
                    {collapsed ? (
                        <CollapseControl
                            ref={toggleRef}
                            collapsed
                            onToggle={toggleCollapsed}
                            controlsId={railId}
                        />
                    ) : (
                        <>
                            <BrandLockup className="min-w-0 flex-1" />
                            <CollapseControl
                                ref={toggleRef}
                                collapsed={false}
                                onToggle={toggleCollapsed}
                                controlsId={railId}
                            />
                        </>
                    )}
                </div>

                <div className="aq-rail-menu">
                    <div
                        ref={keepRailScroll}
                        className="aq-scroll-quiet min-h-0 overflow-y-auto p-3"
                    >
                        <SidebarNav
                            groups={groups}
                            currentPath={currentPath}
                            collapsed={collapsed}
                            badges={badges}
                            onNavigate={closeDrawer}
                        />
                    </div>
                </div>

                <SidebarWater />

                {/* A tinted panel keeps the account text readable over the water. */}
                <div
                    className={cn(
                        'aq-rail-panel mb-3 shrink-0 rounded-xl',
                        collapsed ? 'mx-2 py-2' : 'mx-3 p-2',
                    )}
                >
                    <SidebarAccountFooter collapsed={collapsed} />
                </div>
            </aside>

            {open ? (
                <Sheet open={open} onOpenChange={onOpenChange}>
                    <SheetContent
                        id={panelId}
                        side="left"
                        className="aq-rail dark w-80 max-w-[85vw] gap-0 bg-aq-base p-0 data-[side=left]:border-r-0 text-surface-0"
                    >
                        <SheetTitle className="sr-only">Navigation</SheetTitle>

                        <div className="flex h-16 shrink-0 items-center px-4 pe-12">
                            <BrandLockup onClick={closeDrawer} />
                        </div>

                        <div className="aq-rail-menu">
                            <div className="aq-scroll-quiet min-h-0 overflow-y-auto p-3">
                                <SidebarNav
                                    groups={groups}
                                    currentPath={currentPath}
                                    collapsed={false}
                                    badges={badges}
                                    onNavigate={closeDrawer}
                                />
                            </div>
                        </div>

                        <SidebarWater />

                        <div className="aq-rail-panel mx-3 mb-3 shrink-0 rounded-xl p-2">
                            <SidebarAccountFooter collapsed={false} />
                        </div>
                    </SheetContent>
                </Sheet>
            ) : (
                /*
                 * Keep the id the header trigger points at in the DOM while the
                 * drawer is closed; `aria-controls` must never be a dangling
                 * IDREF (the section panels use the same pattern).
                 */
                <div id={panelId} hidden />
            )}
        </>
    );
}
