// @vitest-environment jsdom
import { readFileSync } from 'node:fs';
import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import AqWaveBackground from './AqWaveBackground';

const css = readFileSync('resources/css/globals.css', 'utf8');

describe('AqWaveBackground', () => {
    afterEach(cleanup);

    it('is one decorative wave for both themes, tablet up', () => {
        const wave = render(<AqWaveBackground />).container.querySelector('svg');

        expect(wave?.getAttribute('aria-hidden')).toBe('true');
        expect(wave?.classList.contains('md:block')).toBe(true);
        expect(wave?.getAttribute('class')).not.toContain('dark:');
        expect(wave?.querySelectorAll('path.aq-wave-drift')).toHaveLength(3);
    });

    /*
     * WCAG 2.2.2: motion that starts by itself and runs past five seconds needs a
     * pause control. This one has none, so it must stay short and never loop.
     */
    it('stops before five seconds and only moves when motion is welcome', () => {
        const block =
            /@media \(prefers-reduced-motion: no-preference\) \{([\s\S]*?)\n\}/.exec(css)?.[1] ??
            '';
        const seconds = [...block.matchAll(/(?<![\w-])([\d.]+)s\b/g)].map((match) =>
            Number(match[1]),
        );

        expect(block).toContain('aq-wave-drift');
        expect(block).not.toContain('infinite');
        expect(seconds.length).toBeGreaterThan(0);
        expect(Math.max(...seconds)).toBeLessThan(5);
    });
});
