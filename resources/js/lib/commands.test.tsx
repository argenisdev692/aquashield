// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { Dialog, DialogContent, DialogTitle } from '@/Components/ui/dialog';
import { Sheet, SheetContent, SheetTitle } from '@/Components/ui/sheet';
import { hasOpenDialog } from './commands';

afterEach(cleanup);

/* Rendered through the real primitives, so a renamed `data-slot` fails here. */
describe('hasOpenDialog', () => {
    it('is false with nothing open', () => {
        expect(hasOpenDialog()).toBe(false);
    });

    it('sees an open dialog', async () => {
        render(
            <Dialog open>
                <DialogContent>
                    <DialogTitle>Delete record?</DialogTitle>
                </DialogContent>
            </Dialog>,
        );
        await screen.findByRole('dialog');

        expect(hasOpenDialog()).toBe(true);
    });

    it('sees an open sheet', async () => {
        render(
            <Sheet open>
                <SheetContent>
                    <SheetTitle>Lead</SheetTitle>
                </SheetContent>
            </Sheet>,
        );
        await screen.findByRole('dialog');

        expect(hasOpenDialog()).toBe(true);
    });
});
