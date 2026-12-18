/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

const read = (path: string): string => readFileSync(`resources/${path}`, 'utf8');

const GUEST_SOURCES = [
    'js/Components/WelcomeHeader.tsx',
    'js/Components/WelcomeHero.tsx',
    'js/Components/WelcomeWhy.tsx',
    'js/Components/WelcomeMockup.tsx',
    'js/Components/WelcomeBrandMoment.tsx',
    'js/Components/WelcomePaths.tsx',
    'js/Components/WelcomeFooter.tsx',
    'js/Layouts/AuthLayout.tsx',
];

/*
 * WCAG 2.2.2: motion that starts by itself and runs past five seconds needs a
 * pause control. These screens have none, so nothing on them may loop.
 */
describe('guest motion', () => {
    it.each(GUEST_SOURCES)('%s runs no endless animation', (path) => {
        expect(read(path)).not.toMatch(/animate-\[[^\]]*infinite/);
    });

    it('declares no endless animation in the stylesheet', () => {
        expect(read('css/globals.css').match(/animation:[^;]*\binfinite\b[^;]*;/g)).toBeNull();
    });

    it('keeps the shared entrance variants within 0.4 s', () => {
        const durations = [
            ...read('js/lib/motion.ts').matchAll(/(?:MOTION_DURATION =|duration:) ([\d.]+)/g),
        ].map((match) => Number(match[1]));

        expect(durations.length).toBeGreaterThan(0);
        expect(Math.max(...durations)).toBeLessThanOrEqual(0.4);
    });

    it.each(GUEST_SOURCES)('%s takes its icons from lucide-react', (path) => {
        expect(read(path)).not.toContain('<svg');
    });
});
