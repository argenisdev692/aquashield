/**
 * WelcomeWhy — floating "In the workspace" bar for welcome screen.
 * React port of the Vue WelcomeWhy: whileInView reveal on the one glass panel
 * of the page.
 */
import { motion } from 'framer-motion';
import { Clock, FileText, Users, type LucideIcon } from 'lucide-react';
import { useReveal } from '@/lib/motion';

interface Signal {
    readonly icon: LucideIcon;
    readonly label: string;
}

const TODAY: readonly Signal[] = [
    {
        icon: Clock,
        label: 'Scheduled inspections',
    },
    {
        icon: FileText,
        label: 'Claims in progress',
    },
    {
        icon: Users,
        label: 'Customer records',
    },
];

export default function WelcomeWhy() {
    const reveal = useReveal();

    return (
        <section aria-labelledby="welcome-why-heading" className="relative bg-aq-void">
            <div className="mx-auto w-full max-w-6xl px-6 py-8 sm:px-8 sm:py-10 lg:px-12">
                <motion.div
                    initial="hidden"
                    whileInView="show"
                    viewport={{ once: true, margin: '-80px' }}
                    variants={reveal}
                    className="aq-glass flex flex-wrap items-center gap-x-8 gap-y-5 rounded-2xl px-6 py-5"
                >
                    <h2
                        id="welcome-why-heading"
                        className="text-xs font-semibold tracking-[0.18em] text-aq-ink-muted uppercase"
                    >
                        In the workspace
                    </h2>

                    <ul className="flex flex-wrap items-center gap-3">
                        {TODAY.map((signal, index) => (
                            <li
                                key={signal.label}
                                className="aq-levitate flex items-center gap-2.5 rounded-xl border border-aq-line bg-aq-elevated/60 px-4 py-3 shadow-lg shadow-aq-void/50"
                                style={{ animationDelay: `${index * -2}s` }}
                            >
                                <signal.icon
                                    aria-hidden="true"
                                    strokeWidth={1.6}
                                    className="size-4 shrink-0 text-aq-accent"
                                />
                                <span className="text-xs font-semibold text-aq-ink-soft">
                                    {signal.label}
                                </span>
                            </li>
                        ))}
                    </ul>
                </motion.div>
            </div>
        </section>
    );
}
