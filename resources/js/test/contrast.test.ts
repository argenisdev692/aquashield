/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { buttonVariants } from '../Components/ui/button';

/**
 * WCAG 2.2 AA contrast, computed from the token layer instead of measured in a
 * browser. jsdom cannot paint, so `axe` disables `color-contrast`; this suite is
 * the other half: it reads `globals.css`, resolves the raw hex tokens and
 * asserts the pairs that actually carry text.
 *
 * It exists because a measured review found `dark:text-surface-400` on a dark
 * card at **4.25:1** — below the 4.5 floor — across 100+ call sites. The fix was
 * to use the token the file already documents as the muted text colour
 * (`--p-text-muted-color: var(--p-surface-300)`), so these assertions keep the
 * two in lockstep.
 */
const CSS = readFileSync(fileURLToPath(new URL('../../css/globals.css', import.meta.url)), 'utf8');

type Tokens = Record<string, string>;

/** Collect `--token: #hex` per top-level block (`:root`, `.dark`, `@theme`). */
const parseTokens = (css: string): Record<string, Tokens> => {
    const blocks: Record<string, Tokens> = {};
    let selector: string | null = null;

    for (const rawLine of css.split('\n')) {
        const line = rawLine.trim();

        const open = /^(:root|\.dark|@theme)\s*\{$/.exec(line);

        if (open !== null) {
            selector = open[1];
            blocks[selector] ??= {};

            continue;
        }

        if (line === '}') {
            selector = null;

            continue;
        }

        if (selector === null) {
            continue;
        }

        const token = /^(--[\w-]+):\s*(#[0-9a-fA-F]{3,8})\s*;/.exec(line);

        if (token !== null) {
            blocks[selector][token[1]] = token[2];
        }
    }

    return blocks;
};

const blocks = parseTokens(CSS);

type Mode = 'light' | 'dark' | 'brand';

/**
 * Resolve inside the cascade for the mode the pair is rendered in. `.dark`
 * overrides only exist for a handful of tokens, so the order matters: reading
 * `.dark` first for a light pair would return the dark brand colour.
 */
const token = (name: string, mode: Mode): string => {
    const order: Record<Mode, Array<Tokens | undefined>> = {
        light: [blocks[':root'], blocks['@theme']],
        dark: [blocks['.dark'], blocks[':root'], blocks['@theme']],
        brand: [blocks['@theme'], blocks[':root']],
    };

    for (const block of order[mode]) {
        const value = block?.[name];

        if (value !== undefined) {
            return value;
        }
    }

    throw new Error(`Token ${name} not found in globals.css (${mode})`);
};

const channel = (value: number): number => {
    const srgb = value / 255;

    return srgb <= 0.03928 ? srgb / 12.92 : ((srgb + 0.055) / 1.055) ** 2.4;
};

const luminance = (hex: string): number => {
    const normalized = hex.replace('#', '');
    const full =
        normalized.length === 3
            ? normalized
                  .split('')
                  .map((part) => part + part)
                  .join('')
            : normalized;

    const [r, g, b] = [0, 2, 4].map((offset) =>
        channel(Number.parseInt(full.slice(offset, offset + 2), 16)),
    );

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

const contrast = (foreground: string, background: string): number => {
    const a = luminance(foreground);
    const b = luminance(background);

    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
};

interface Pair {
    label: string;
    foreground: string;
    background: string;
    mode: Mode;
}

const AA = 4.5;
const NON_TEXT = 3;

const mix = (foreground: string, background: string, alpha: number): string => {
    const parse = (hex: string): number[] => {
        const normalized = hex.replace('#', '');
        const full =
            normalized.length === 3
                ? normalized
                      .split('')
                      .map((part) => part + part)
                      .join('')
                : normalized;

        return [0, 2, 4].map((offset) => Number.parseInt(full.slice(offset, offset + 2), 16));
    };

    const fg = parse(foreground);
    const bg = parse(background);
    const blended = fg.map((component, index) =>
        Math.round(component * alpha + (bg[index] ?? 0) * (1 - alpha)),
    );

    return `#${blended.map((component) => component.toString(16).padStart(2, '0')).join('')}`;
};

interface TintPair {
    label: string;
    foreground: string;
    tint: string;
    base: string;
    mode: Mode;
}

const tintPairs: TintPair[] = [
    {
        label: 'success tag text on its 10% tint',
        foreground: '--color-aq-success-strong',
        tint: '--color-aq-success',
        base: '--p-surface-0',
        mode: 'light',
    },
    {
        label: 'warning tag text on its 10% tint',
        foreground: '--color-aq-warning-strong',
        tint: '--color-aq-warning',
        base: '--p-surface-0',
        mode: 'light',
    },
    {
        label: 'danger tag text on its 10% tint',
        foreground: '--color-aq-danger-strong',
        tint: '--color-aq-danger',
        base: '--p-surface-0',
        mode: 'light',
    },
    {
        label: 'success tag text on its dark 10% tint',
        foreground: '--color-aq-success-strong',
        tint: '--color-aq-success',
        base: '--p-surface-900',
        mode: 'dark',
    },
    {
        label: 'warning tag text on its dark 10% tint',
        foreground: '--color-aq-warning-strong',
        tint: '--color-aq-warning',
        base: '--p-surface-900',
        mode: 'dark',
    },
    {
        label: 'danger tag text on its dark 10% tint',
        foreground: '--color-aq-danger-strong',
        tint: '--color-aq-danger',
        base: '--p-surface-900',
        mode: 'dark',
    },
    {
        label: 'danger warning text on its 10% tint over the light canvas',
        foreground: '--color-aq-danger-strong',
        tint: '--color-aq-danger',
        base: '--p-surface-50',
        mode: 'light',
    },
    {
        label: 'danger warning text on its 10% tint over the dark canvas',
        foreground: '--color-aq-danger-strong',
        tint: '--color-aq-danger',
        base: '--p-surface-950',
        mode: 'dark',
    },
];

const pairs: Pair[] = [
    {
        label: 'body text on the light canvas',
        foreground: '--p-surface-700',
        background: '--p-surface-50',
        mode: 'light',
    },
    {
        label: 'secondary text on a light card',
        foreground: '--p-surface-600',
        background: '--p-surface-0',
        mode: 'light',
    },
    {
        label: 'muted text on the light canvas',
        foreground: '--p-surface-500',
        background: '--p-surface-50',
        mode: 'light',
    },
    {
        label: 'secondary text on the light canvas',
        foreground: '--p-surface-600',
        background: '--p-surface-50',
        mode: 'light',
    },
    {
        label: 'accent text on the light canvas',
        foreground: '--color-aq-accent-text',
        background: '--p-surface-50',
        mode: 'light',
    },
    {
        label: 'primary button label on a light ground',
        foreground: '--aq-action-ink',
        background: '--aq-action',
        mode: 'light',
    },
    {
        label: 'hovered primary button label on a light ground',
        foreground: '--aq-action-ink',
        background: '--aq-action-hover',
        mode: 'light',
    },
    {
        label: 'primary button label on a dark ground',
        foreground: '--aq-action-ink',
        background: '--aq-action',
        mode: 'dark',
    },
    {
        label: 'hovered primary button label on a dark ground',
        foreground: '--aq-action-ink',
        background: '--aq-action-hover',
        mode: 'dark',
    },
    {
        label: 'body text on a dark card',
        foreground: '--p-surface-300',
        background: '--p-surface-900',
        mode: 'dark',
    },
    {
        label: 'body text on the dark canvas',
        foreground: '--p-surface-300',
        background: '--p-surface-950',
        mode: 'dark',
    },
    {
        label: 'muted text on an elevated dark surface',
        foreground: '--p-surface-300',
        background: '--p-surface-800',
        mode: 'dark',
    },
    {
        label: 'brand ink on the auth shell',
        foreground: '--color-aq-ink',
        background: '--color-aq-void',
        mode: 'brand',
    },
    {
        label: 'soft ink on the auth shell',
        foreground: '--color-aq-ink-soft',
        background: '--color-aq-void',
        mode: 'brand',
    },
    {
        label: 'brand ink on the navy detail card',
        foreground: '--color-aq-ink',
        background: '--color-aq-base',
        mode: 'brand',
    },
    {
        label: 'soft ink on the navy detail card',
        foreground: '--color-aq-ink-soft',
        background: '--color-aq-base',
        mode: 'brand',
    },
    {
        label: 'accent icon on the navy detail card',
        foreground: '--color-aq-accent',
        background: '--color-aq-base',
        mode: 'brand',
    },
    {
        label: 'muted ink on the auth shell',
        foreground: '--color-aq-ink-muted',
        background: '--color-aq-void',
        mode: 'brand',
    },
    {
        label: 'accent link on the auth shell',
        foreground: '--color-aq-accent',
        background: '--color-aq-void',
        mode: 'brand',
    },
    {
        label: 'warning text on the auth shell',
        foreground: '--color-aq-warning',
        background: '--color-aq-void',
        mode: 'brand',
    },
    {
        label: 'menu text on the navy rail',
        foreground: '--p-surface-300',
        background: '--color-aq-base',
        mode: 'brand',
    },
    {
        label: 'active menu text on the navy rail',
        foreground: '--p-surface-0',
        background: '--color-aq-base',
        mode: 'brand',
    },
    {
        label: 'menu text on the petrol foot of the dark rail',
        foreground: '--p-surface-300',
        background: '--color-aq-petrol',
        mode: 'brand',
    },
    {
        label: 'error text on a light card',
        foreground: '--color-aq-danger-strong',
        background: '--p-surface-0',
        mode: 'light',
    },
    {
        label: 'error text on a dark card',
        foreground: '--color-aq-danger-strong',
        background: '--p-surface-900',
        mode: 'dark',
    },
    {
        label: 'accent text on a light card',
        foreground: '--color-aq-accent-text',
        background: '--p-surface-0',
        mode: 'light',
    },
    {
        label: 'accent text on a dark card',
        foreground: '--color-aq-accent-text',
        background: '--p-surface-900',
        mode: 'dark',
    },
];

describe('design token contrast (WCAG AA, normal text)', () => {
    it('parses the token blocks it depends on', () => {
        expect(Object.keys(blocks)).toEqual(expect.arrayContaining([':root', '.dark', '@theme']));
        expect(blocks[':root']['--p-surface-900']).toMatch(/^#[0-9a-fA-F]{6}$/);
    });

    it.each(pairs)('$label meets 4.5:1', ({ foreground, background, mode }) => {
        const fg = token(foreground, mode);
        const bg = token(background, mode);
        const ratio = contrast(fg, bg);

        expect(
            Number(ratio.toFixed(2)),
            `${foreground} (${fg}) on ${background} (${bg}) = ${ratio.toFixed(2)}:1`,
        ).toBeGreaterThanOrEqual(AA);
    });

    it.each(tintPairs)('$label meets 4.5:1', ({ foreground, tint, base, mode }) => {
        const fg = token(foreground, mode);
        const background = mix(token(tint, mode), token(base, mode), 0.1);
        const ratio = contrast(fg, background);

        expect(
            Number(ratio.toFixed(2)),
            `${foreground} (${fg}) on ${tint} @10% over ${base} (${background}) = ${ratio.toFixed(2)}:1`,
        ).toBeGreaterThanOrEqual(AA);
    });

    it('keeps the active rail row readable on both ends of the dark gradient', () => {
        for (const ground of ['--color-aq-base', '--color-aq-petrol']) {
            const fill = mix(
                token('--color-aq-accent-deep', 'brand'),
                token(ground, 'brand'),
                0.35,
            );

            expect(contrast(token('--p-surface-0', 'brand'), fill)).toBeGreaterThanOrEqual(AA);
        }
    });

    it('keeps rail text readable on the veil, even over white foam', () => {
        const rule = /\.aq-rail-veil \{[^}]*\}/.exec(CSS)?.[0] ?? '';
        // The last stop holds from the splash down to the foot of the rail.
        const alpha = [...rule.matchAll(/var\(--aq-rail-veil\) (\d+)%/g)].at(-1);

        expect(alpha).toBeDefined();

        // The dark veil is void navy tinted with petrol; read the tint from the CSS.
        const tint =
            /color-mix\(in srgb, var\(--color-aq-petrol\) (\d+)%, var\(--color-aq-void\)\)/.exec(
                CSS,
            );
        const darkVeil = mix(
            token('--color-aq-petrol', 'brand'),
            token('--color-aq-void', 'brand'),
            Number(tint?.[1]) / 100,
        );

        expect(tint).not.toBeNull();

        for (const veil of [token('--color-aq-base', 'brand'), darkVeil]) {
            const ground = mix(veil, token('--p-surface-0', 'brand'), Number(alpha?.[1]) / 100);

            expect(contrast(token('--p-surface-300', 'brand'), ground)).toBeGreaterThanOrEqual(AA);
        }
    });

    it('keeps the focus indicator above the non-text 3:1 floor', () => {
        const backgrounds = {
            light: ['--p-surface-0', '--p-surface-50'],
            dark: ['--p-surface-900', '--p-surface-950'],
        } as const;

        for (const mode of ['light', 'dark'] as const) {
            for (const background of backgrounds[mode]) {
                const ratio = contrast(token('--color-aq-focus', mode), token(background, mode));

                expect(Number(ratio.toFixed(2))).toBeGreaterThanOrEqual(NON_TEXT);
            }
        }
    });

    /*
     * The surface scale does not flip with the theme, so a hover that only says
     * `text-surface-900` is navy on navy in the dark.
     */
    it('keeps a hovered ghost button readable in both themes', () => {
        const classes = buttonVariants({ variant: 'ghost' }).split(' ');
        const hovers = [
            { mode: 'light', fill: '100', ink: '900', prefix: '' },
            { mode: 'dark', fill: '800', ink: '0', prefix: 'dark:' },
        ] as const;

        for (const { mode, fill, ink, prefix } of hovers) {
            expect(classes).toContain(`${prefix}hover:bg-surface-${fill}`);
            expect(classes).toContain(`${prefix}hover:text-surface-${ink}`);
            expect(
                contrast(token(`--p-surface-${ink}`, mode), token(`--p-surface-${fill}`, mode)),
            ).toBeGreaterThanOrEqual(AA);
        }
    });

    it('keeps control borders above the non-text 3:1 floor', () => {
        const pairs = {
            light: { border: '--p-surface-500', backgrounds: ['--p-surface-0', '--p-surface-50'] },
            dark: {
                border: '--p-surface-400',
                backgrounds: ['--p-surface-950', '--p-surface-900'],
            },
        } as const;

        for (const mode of ['light', 'dark'] as const) {
            for (const background of pairs[mode].backgrounds) {
                const ratio = contrast(token(pairs[mode].border, mode), token(background, mode));

                expect(Number(ratio.toFixed(2))).toBeGreaterThanOrEqual(NON_TEXT);
            }
        }
    });

    it('keeps accent text readable on its own tint (count badge, avatar initials)', () => {
        // The darkest case: a 15% badge inside a 10% trigger fill on white.
        const trigger = mix(
            token('--color-aq-accent', 'light'),
            token('--p-surface-0', 'light'),
            0.1,
        );
        const badge = mix(token('--color-aq-accent', 'light'), trigger, 0.15);

        expect(contrast(token('--color-aq-accent-text', 'light'), badge)).toBeGreaterThanOrEqual(
            AA,
        );
    });

    /*
     * `--destructive` is the shadcn name for the danger text colour. The raw
     * Tailwind red it replaced was 4.01:1 on the button's own tint.
     */
    it('keeps a destructive button readable at rest and hovered', () => {
        const app = readFileSync(
            fileURLToPath(new URL('../../css/app.css', import.meta.url)),
            'utf8',
        );

        expect(app.match(/--destructive: var\(--color-aq-danger-strong\);/g)).toHaveLength(2);

        const classes = buttonVariants({ variant: 'destructive' }).split(' ');
        const states = [
            { mode: 'light', card: '--p-surface-0', alphas: [0.1, 0.15], prefix: '' },
            { mode: 'dark', card: '--p-surface-900', alphas: [0.15, 0.2], prefix: 'dark:' },
        ] as const;

        for (const { mode, card, alphas, prefix } of states) {
            const [rest, hover] = alphas;

            expect(classes).toContain(`${prefix}bg-destructive/${rest * 100}`);
            expect(classes).toContain(`${prefix}hover:bg-destructive/${hover * 100}`);

            const ink = token('--color-aq-danger-strong', mode);

            for (const alpha of alphas) {
                const fill = mix(ink, token(card, mode), alpha);

                expect(contrast(ink, fill)).toBeGreaterThanOrEqual(AA);
            }
        }
    });

    it('keeps a warning button readable on a card', () => {
        expect(buttonVariants({ variant: 'warning' }).split(' ')).toContain(
            'text-aq-warning-strong',
        );

        for (const [mode, card] of [
            ['light', '--p-surface-0'],
            ['dark', '--p-surface-900'],
        ] as const) {
            const ink = token('--color-aq-warning-strong', mode);
            const hover = mix(
                token('--color-aq-warning', mode),
                token(card, mode),
                mode === 'light' ? 0.1 : 0.15,
            );

            expect(contrast(ink, hover)).toBeGreaterThanOrEqual(AA);
        }
    });

    it('gives buttons the same focus outline as the shell, and never cancels it', () => {
        const classes = buttonVariants().split(' ');

        expect(classes).toContain('focus-visible:outline-aq-focus');
        expect(classes).toContain('focus-visible:outline-2');
        // Tailwind's `outline-none` sets the style that `outline-2` reads.
        expect(classes).not.toContain('outline-none');
    });

    it('documents why surface-400 is not a text token on a card', () => {
        // The file says so next to `--p-text-muted-color`: -400 reads at 4.25:1
        // on surface-900. Pinning it keeps a future palette edit from promoting
        // it back to text (the 100+ `dark:text-surface-400` call sites).
        const ratio = contrast(
            token('--p-surface-400', 'light'),
            token('--p-surface-900', 'light'),
        );

        expect(Number(ratio.toFixed(2))).toBeLessThan(AA);
    });
});
