// @vitest-environment jsdom
import { readFileSync } from 'node:fs';
import { cleanup, render } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import AqWaveBackground from './AqWaveBackground';
import HeaderWavePhoto from './HeaderWavePhoto';

const css = readFileSync('resources/css/globals.css', 'utf8');

describe('AqWaveBackground', () => {
    afterEach(cleanup);

    it('is the dark theme wave and stays still unless asked to drift', () => {
        const wave = render(<AqWaveBackground />).container.querySelector('svg');

        expect(wave?.classList.contains('dark:md:block')).toBe(true);
        expect(wave?.classList.contains('aq-wave-drift')).toBe(false);
    });

    it('gives the light theme a decorative photo instead', () => {
        const photo = render(<HeaderWavePhoto />).container.querySelector('img');

        expect(photo?.getAttribute('alt')).toBe('');
        expect(photo?.classList.contains('dark:md:hidden')).toBe(true);
    });

    it('is decoration that drifts in once', () => {
        const wave = render(<AqWaveBackground drift />).container.querySelector('svg');

        expect(wave?.getAttribute('aria-hidden')).toBe('true');
        expect(wave?.classList.contains('aq-wave-drift')).toBe(true);
    });

    /*
     * WCAG 2.2.2: motion that starts by itself and runs past five seconds needs a
     * pause control. This one has none, so it must stay short and never loop.
     */
    it('stops before five seconds and only moves when motion is welcome', () => {
        const rule =
            /@media \(prefers-reduced-motion: no-preference\) \{\s*\.aq-wave-drift \{\s*animation: ([^;]+);/.exec(
                css,
            )?.[1] ?? '';
        const seconds = Number(/([\d.]+)s\b/.exec(rule)?.[1]);

        expect(rule).toContain('aq-wave-drift');
        expect(rule).not.toContain('infinite');
        expect(seconds).toBeGreaterThan(0);
        expect(seconds).toBeLessThan(5);
    });
});
