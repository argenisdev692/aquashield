// @vitest-environment jsdom
import { act, cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { reportClientError } from '@/lib/client-log';
import WelcomeBrandMoment from './WelcomeBrandMoment';

const report = vi.hoisted(() => vi.fn<typeof reportClientError>());

vi.mock('@/lib/client-log', () => ({ reportClientError: report }));
vi.mock('@/Components/BrandMarkScene', () => ({
    default: () => {
        throw new Error('Error creating WebGL context.');
    },
}));

/* jsdom has no layout, so the test decides when the band scrolls into view. */
const observed: Array<() => void> = [];

class VisibleOnDemand {
    constructor(private readonly callback: (entries: Array<{ isIntersecting: boolean }>) => void) {}

    observe(): void {
        observed.push(() => this.callback([{ isIntersecting: true }]));
    }

    disconnect(): void {}
}

describe('WelcomeBrandMoment', () => {
    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        observed.length = 0;
    });

    it('keeps the section and the still mark when the 3D scene cannot render', async () => {
        vi.stubGlobal('IntersectionObserver', VisibleOnDemand);
        vi.spyOn(console, 'error').mockImplementation(() => {});

        const { container } = render(<WelcomeBrandMoment />);

        await act(async () => observed.forEach((reveal) => reveal()));

        await vi.waitFor(() => expect(report).toHaveBeenCalledWith('render', expect.any(Error)));
        expect(screen.getByRole('heading', { name: 'One shield. Every job.' })).toBeDefined();
        expect(container.querySelector('.aq-mark')?.parentElement?.className).toContain(
            'opacity-100',
        );
    });
});
