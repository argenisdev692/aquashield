// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { lazy } from 'react';
import { LazyDialog, LazyPanel } from './LazyBoundaries';

vi.mock('@/lib/client-log', () => ({ reportClientError: () => undefined }));

/** A chunk the server no longer has. */
const gone = () =>
    lazy(() => Promise.reject<{ default: () => null }>(new Error('Failed to fetch chunk')));

beforeEach(() => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);
});

afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
});

describe('dashboard lazy boundaries', () => {
    it('keeps the rest of the screen when a panel chunk is missing', async () => {
        const Missing = gone();

        render(
            <>
                <h1>Dashboard</h1>
                <LazyPanel fallback={<p>Loading</p>}>
                    <Missing />
                </LazyPanel>
            </>,
        );

        expect((await screen.findByRole('alert')).textContent).toContain('could not be loaded');
        expect(screen.getByRole('heading', { name: 'Dashboard' })).toBeTruthy();
        expect(screen.getByRole('button', { name: 'Reload page' })).toBeTruthy();
    });

    it('says so in a dismissible dialog when a form chunk is missing', async () => {
        const Missing = gone();
        const onClose = vi.fn<() => void>();

        render(
            <LazyDialog onClose={onClose}>
                <Missing />
            </LazyDialog>,
        );

        await screen.findByRole('dialog');
        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));

        expect(onClose).toHaveBeenCalledTimes(1);
    });
});
