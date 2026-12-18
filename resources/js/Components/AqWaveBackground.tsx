/**
 * Decorative flowing wave behind the top right of every app page. Dark mode and
 * tablet up only: a light page shows `HeaderWavePhoto`, and on a narrow screen it
 * competes with text. With `drift` it slides in once (`aq-wave-drift`), then
 * stays still; the shell asks for that on the dashboard alone, so list pages do
 * not replay it on each visit. The whole SVG moves and there are no filters, so
 * the strands are not recalculated.
 */
import { useId } from 'react';
import { cn } from '@/lib/utils';

/* The wave is the space between two curves; the strands are interpolated across it. */
const CREST = [360, 150, 560, 190, 700, 20, 880, 40, 1000, 52, 1070, 130, 1240, 20];
const TROUGH = [330, 205, 580, 215, 690, 110, 880, 105, 1030, 100, 1090, 200, 1240, 140];
const STRANDS = 18;

const curve = ([x0, y0, ...rest]: number[]): string =>
    `M${x0} ${y0} C${rest.slice(0, 6).join(' ')} C${rest.slice(6).join(' ')}`;

const between = (ratio: number): number[] =>
    CREST.map((value, index) => Math.round(value + ((TROUGH[index] ?? value) - value) * ratio));

const strands = Array.from({ length: STRANDS }, (_, index) => ({
    path: curve(between(index / (STRANDS - 1))),
    opacity: (0.5 - index * 0.022).toFixed(2),
}));

const [t0, t1, t2, t3, t4, t5, t6, t7, t8, t9, t10, t11, t12, t13] = TROUGH;
const ribbon = `${curve(CREST)} L${t12} ${t13} C${t10} ${t11} ${t8} ${t9} ${t6} ${t7} C${t4} ${t5} ${t2} ${t3} ${t0} ${t1} Z`;

export default function AqWaveBackground({ drift = false }: { drift?: boolean }) {
    const id = useId();
    const fadeId = `${id}-fade`;
    const glowId = `${id}-glow`;

    return (
        <svg
            data-wave
            aria-hidden="true"
            focusable="false"
            viewBox="320 0 880 240"
            preserveAspectRatio="none"
            className={cn(
                'pointer-events-none absolute -top-8 -right-4 -z-10 hidden h-72 w-3/5 opacity-55 sm:-right-6 lg:-right-8 dark:md:block',
                drift && 'aq-wave-drift',
            )}
        >
            <defs>
                {/* Transparent at the left edge, so the strands never reach the page title. */}
                <linearGradient id={fadeId} gradientUnits="userSpaceOnUse" x1="330" x2="1200">
                    <stop
                        offset="0"
                        className="text-aq-accent"
                        stopColor="currentColor"
                        stopOpacity="0"
                    />
                    <stop offset="0.55" className="text-aq-accent-soft" stopColor="currentColor" />
                    <stop
                        offset="1"
                        className="text-aq-accent-deep"
                        stopColor="currentColor"
                        stopOpacity="0.1"
                    />
                </linearGradient>
                <radialGradient id={glowId}>
                    <stop
                        offset="0"
                        className="text-aq-accent"
                        stopColor="currentColor"
                        stopOpacity="0.2"
                    />
                    <stop
                        offset="1"
                        className="text-aq-accent"
                        stopColor="currentColor"
                        stopOpacity="0"
                    />
                </radialGradient>
            </defs>

            <ellipse cx="900" cy="110" rx="300" ry="110" fill={`url(#${glowId})`} />
            <path d={ribbon} fill={`url(#${fadeId})`} opacity="0.13" />
            <g fill="none" stroke={`url(#${fadeId})`}>
                {strands.map((strand) => (
                    <path
                        key={strand.path}
                        d={strand.path}
                        opacity={strand.opacity}
                        vectorEffect="non-scaling-stroke"
                    />
                ))}
                <path
                    d={curve(CREST)}
                    strokeWidth="2"
                    opacity="0.75"
                    vectorEffect="non-scaling-stroke"
                />
            </g>
        </svg>
    );
}
