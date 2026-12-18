/**
 * WelcomePaths — four entries, one per working screen.
 * React port of the Vue WelcomePaths: whileInView reveal with per-card stagger.
 */
import { motion } from 'framer-motion';
import { Link } from '@inertiajs/react';
import { ArrowRight, Calendar, FileText, SquareKanban, Users, type LucideIcon } from 'lucide-react';
import { useReveal } from '@/lib/motion';

interface WorkspaceSurface {
    readonly title: string;
    readonly body: string;
    readonly action: string;
    readonly href: string;
    readonly icon: LucideIcon;
}

const SURFACES: readonly WorkspaceSurface[] = [
    {
        title: 'Lead pipeline',
        body: 'Every lead and its stage, from first contact onward.',
        action: 'Open pipeline',
        href: '/leads/board',
        icon: SquareKanban,
    },
    {
        title: 'Inspections',
        body: 'The appointment calendar: what is booked, and when.',
        action: 'Open appointments',
        href: '/appointments',
        icon: Calendar,
    },
    {
        title: 'Customers & properties',
        body: 'Contacts and addresses, with the properties that belong to each customer.',
        action: 'Open customers',
        href: '/customers',
        icon: Users,
    },
    {
        title: 'Insurance claims',
        body: 'Each claim with its status, documents and public adjuster.',
        action: 'Open claims',
        href: '/claims',
        icon: FileText,
    },
];

function SurfaceCard({ surface, index }: { surface: WorkspaceSurface; index: number }) {
    /*
     * `useReveal` subscribes to `useReducedMotion`, so it is a real hook and
     * must run in a component body. Calling it inside the `.map()` below would
     * change the hook order when the surface list changes and it makes React
     * Compiler skip the whole page.
     */
    const variants = useReveal(index);

    return (
        <motion.div
            initial="hidden"
            whileInView="show"
            viewport={{ once: true, margin: '-60px' }}
            variants={variants}
            className="h-full"
        >
            <Link
                href={surface.href}
                className="group flex h-full flex-col rounded-2xl border border-aq-line bg-aq-elevated/40 p-6 transition-[transform,border-color,background-color] duration-200 hover:-translate-y-1 hover:border-aq-line-strong hover:bg-aq-overlay/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent motion-reduce:transform-none motion-reduce:transition-none"
            >
                <span className="inline-flex size-11 items-center justify-center rounded-xl border border-aq-line bg-aq-base/60 text-aq-accent transition-transform duration-300 group-hover:scale-105 motion-reduce:transform-none">
                    <surface.icon aria-hidden="true" strokeWidth={1.6} className="size-5" />
                </span>
                <span className="mt-5 text-base font-bold text-aq-ink">{surface.title}</span>
                <span className="mt-2 flex-1 text-sm leading-relaxed text-aq-ink-soft">
                    {surface.body}
                </span>
                <span className="mt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-aq-accent">
                    {surface.action}
                    <ArrowRight
                        aria-hidden="true"
                        strokeWidth={1.8}
                        className="size-4 transition-transform duration-200 group-hover:translate-x-0.5 motion-reduce:transform-none"
                    />
                </span>
            </Link>
        </motion.div>
    );
}

export default function WelcomePaths() {
    const headingVariants = useReveal(0);

    return (
        <section id="workspace" aria-labelledby="paths-heading" className="relative bg-aq-void">
            <div
                aria-hidden="true"
                className="mx-auto h-px w-full max-w-6xl bg-linear-to-r from-transparent via-aq-accent/25 to-transparent"
            />

            <div className="mx-auto w-full max-w-6xl px-6 pt-14 pb-16 sm:px-8 lg:px-12 lg:pt-18 lg:pb-20">
                <motion.div
                    initial="hidden"
                    whileInView="show"
                    viewport={{ once: true, margin: '-80px' }}
                    variants={headingVariants}
                    className="max-w-2xl"
                >
                    <p className="text-xs font-semibold tracking-[0.18em] text-aq-accent uppercase">
                        Inside the workspace
                    </p>
                    <h2
                        id="paths-heading"
                        className="mt-4 text-3xl font-bold tracking-[-0.02em] text-balance text-aq-ink sm:text-4xl"
                    >
                        From first call to claim, in one place.
                    </h2>
                    <p className="mt-4 max-w-xl leading-relaxed text-aq-ink-soft">
                        Each card opens the screen where that work happens.
                    </p>
                </motion.div>

                <div className="mt-10 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {SURFACES.map((surface, surfaceIndex) => (
                        <SurfaceCard key={surface.title} surface={surface} index={surfaceIndex} />
                    ))}
                </div>
            </div>
        </section>
    );
}
