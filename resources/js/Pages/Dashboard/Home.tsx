/**
 * The generic home: what `/dashboard` renders for an account that may list
 * neither leads nor appointments.
 *
 * It has no server data of its own. The shortcuts come from the same navigation
 * model and shared permissions as the rail, so the two cannot disagree. A missing
 * tile is a courtesy, never a control: every route re-checks its permission.
 */
import { useId } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, LayoutGrid } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { DASHBOARD_PATH, SETTINGS_NAV, groupedPrimaryNav, type NavItem } from '@/lib/navigation';
import PasskeyPrompt from '@/Pages/Dashboard/components/PasskeyPrompt';

function ShortcutSection({ title, items }: { title: string; items: readonly NavItem[] }) {
    const headingId = useId();

    return (
        <section aria-labelledby={headingId}>
            <h2
                id={headingId}
                className="mb-2 text-xs font-semibold tracking-wide text-surface-600 uppercase dark:text-surface-300"
            >
                {title}
            </h2>
            <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                {items.map(({ href, label, icon: Icon }) => (
                    <li key={href}>
                        <Link
                            href={href}
                            className="group flex h-full items-center gap-3 rounded-xl border border-aq-content-line bg-aq-card p-4 transition-colors duration-150 hover:bg-aq-card-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                        >
                            <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-aq-accent/10 text-aq-accent">
                                <Icon className="size-5" aria-hidden="true" />
                            </span>
                            <span className="min-w-0 flex-1 text-sm font-semibold text-surface-900 dark:text-surface-0">
                                {label}
                            </span>
                            <ArrowRight
                                className="size-4 shrink-0 text-surface-400 transition-transform duration-150 group-hover:translate-x-0.5 motion-reduce:transition-none"
                                aria-hidden="true"
                            />
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function Home() {
    const { authPermissions, canManageStaff, canManageAccess, user, passkeyPrompt } =
        usePage().props;

    // The dashboard row would link to this very page.
    const groups = groupedPrimaryNav(authPermissions, {
        manageStaff: canManageStaff,
        manageAccess: canManageAccess,
    })
        .map((group) => ({
            label: group.label ?? 'General',
            items: group.items.filter((item) => item.href !== DASHBOARD_PATH),
        }))
        .filter((group) => group.items.length > 0);

    return (
        <AppLayout
            title="Dashboard"
            subtitle={user === null ? undefined : `Welcome, ${user.first_name}.`}
        >
            <Head title="Dashboard" />

            <div className="flex flex-col gap-6">
                {passkeyPrompt === true ? <PasskeyPrompt /> : null}

                {groups.length === 0 ? (
                    <div className="flex flex-col items-center rounded-xl border border-dashed border-aq-content-line px-6 py-14 text-center">
                        <span className="grid size-11 place-items-center rounded-xl bg-surface-100 text-surface-500 dark:bg-surface-800 dark:text-surface-300">
                            <LayoutGrid className="size-5" aria-hidden="true" />
                        </span>
                        <h2 className="mt-3 text-sm font-semibold text-surface-900 dark:text-surface-0">
                            No modules yet
                        </h2>
                        <p className="mt-1 max-w-sm text-sm text-surface-600 dark:text-surface-300">
                            Your account does not have access to any module. Ask an administrator to
                            grant it.
                        </p>
                    </div>
                ) : (
                    groups.map((group) => (
                        <ShortcutSection
                            key={group.label}
                            title={group.label}
                            items={group.items}
                        />
                    ))
                )}

                <ShortcutSection title="Your account" items={[SETTINGS_NAV]} />
            </div>
        </AppLayout>
    );
}
