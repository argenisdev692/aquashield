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
 * pause control. These screens have none. The product owner asked for the brand
 * marks, the three workspace cards, the hero's background fields and the shine
 * on the primary buttons to loop anyway, so exactly those are allowed (all stop
 * under reduced motion); nothing else may loop.
 */
const OWNER_APPROVED_LOOPS = [
    'aq-logo-breathe',
    'aq-logo-sweep',
    'aq-mark-tide',
    'aq-mark-crest',
    'aq-levitate',
    'aq-orb-drift',
    'aq-btn-shine-sweep',
    'aq-btn-runner-lap',
    'aq-cta-shine',
];

describe('guest motion', () => {
    it.each(GUEST_SOURCES)('%s runs no endless animation', (path) => {
        expect(read(path)).not.toMatch(/animate-\[[^\]]*infinite/);
    });

    it('loops only what the owner asked for', () => {
        const loops = [
            ...read('css/globals.css').matchAll(/animation:\s*([\w-]+)[^;]*\binfinite\b[^;]*;/g),
        ].map((match) => match[1]);

        expect(loops.sort()).toEqual([...OWNER_APPROVED_LOOPS].sort());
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
