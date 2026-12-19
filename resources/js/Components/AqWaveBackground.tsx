/**
 * The gradient water behind the title of every app page, tablet up only: on a
 * narrow screen it competes with the text. One drawing serves both themes,
 * filled from the brand tokens; `.aq-header-wave` (globals.css) holds the fades
 * and the dark strength. The three layers glide in once and then rest
 * (`aq-wave-drift`): motion that never ends would need a pause control.
 */
import { useId } from 'react';
import { cn } from '@/lib/utils';

/* Back to front: each swell sits a little lower and arrives a little later. */
const LAYERS = [
    {
        id: 'far',
        path: 'M0 150 C190 70 330 190 540 130 S900 20 1200 50 L1200 0 L0 0 Z',
        from: 'text-aq-accent-soft',
        to: 'text-aq-accent',
        opacity: 0.22,
        motion: '',
    },
    {
        id: 'mid',
        path: 'M0 110 C220 30 380 160 620 118 S930 40 1200 122 L1200 0 L0 0 Z',
        from: 'text-aq-accent',
        to: 'text-aq-accent-deep',
        opacity: 0.24,
        motion: 'aq-wave-drift-mid',
    },
    {
        id: 'near',
        path: 'M360 0 C520 92 690 36 850 88 S1090 174 1200 150 L1200 0 Z',
        from: 'text-aq-accent-soft',
        to: 'text-aq-accent-deep',
        opacity: 0.3,
        motion: 'aq-wave-drift-near',
    },
] as const;

export default function AqWaveBackground() {
    const id = useId();

    return (
        <svg
            data-wave
            aria-hidden="true"
            focusable="false"
            viewBox="0 0 1200 200"
            preserveAspectRatio="none"
            className="aq-header-wave -z-10 hidden md:block"
        >
            <defs>
                {LAYERS.map((layer) => (
                    <linearGradient key={layer.id} id={`${id}-${layer.id}`} x1="0" x2="1">
                        <stop
                            offset="0"
                            className={layer.from}
                            stopColor="currentColor"
                            stopOpacity="0.2"
                        />
                        <stop offset="1" className={layer.to} stopColor="currentColor" />
                    </linearGradient>
                ))}
            </defs>

            {LAYERS.map((layer) => (
                <path
                    key={layer.id}
                    d={layer.path}
                    fill={`url(#${id}-${layer.id})`}
                    fillOpacity={layer.opacity}
                    className={cn('aq-wave-drift', layer.motion)}
                />
            ))}
        </svg>
    );
}
