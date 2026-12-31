// @vitest-environment jsdom
import { useState } from 'react';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import ImageLightbox from './ImageLightbox';
import ImagePreview from './ImagePreview';

const images = [1, 2, 3].map((n) => ({ url: `/photo-${n}.webp`, alt: `Photo ${n}` }));

/** The viewer as a screen uses it: previews that set the index. */
function Gallery({ onRetry }: { onRetry?: () => void }) {
    const [viewing, setViewing] = useState<number | null>(null);

    return (
        <>
            {images.map((image, index) => (
                <ImagePreview
                    key={image.url}
                    src={image.url}
                    alt=""
                    viewLabel={`View ${image.alt}`}
                    onView={() => setViewing(index)}
                />
            ))}
            <ImageLightbox
                images={images}
                title="Kitchen"
                index={viewing}
                onIndexChange={setViewing}
                onRetry={onRetry}
            />
        </>
    );
}

const open = async (onRetry?: () => void): Promise<HTMLElement> => {
    render(<Gallery onRetry={onRetry} />);
    fireEvent.click(screen.getByRole('button', { name: 'View Photo 1' }));

    return screen.findByRole('dialog');
};

const shown = (): HTMLImageElement | null =>
    document.querySelector<HTMLImageElement>('[data-lightbox-stage] img');

const click = (name: string): void => {
    fireEvent.click(screen.getByRole('button', { name }));
};

afterEach(() => {
    cleanup();
});

describe('ImageLightbox', () => {
    it('shows nothing until a picture is chosen', () => {
        render(<Gallery />);

        expect(screen.queryByRole('dialog')).toBeNull();
    });

    it('walks the pictures with the arrows and the buttons, and stops at the ends', async () => {
        const dialog = await open();

        fireEvent.keyDown(dialog, { key: 'ArrowLeft' });
        expect(shown()?.getAttribute('src')).toBe('/photo-1.webp');

        fireEvent.keyDown(dialog, { key: 'ArrowRight' });
        expect(shown()?.getAttribute('src')).toBe('/photo-2.webp');

        click('Next image');
        click('Next image');
        expect(shown()?.getAttribute('src')).toBe('/photo-3.webp');
        expect(dialog.textContent).toContain('Image 3 of 3');
    });

    it('starts the focus on Close, never on a disabled button', async () => {
        await open();

        await waitFor(() => {
            expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Close' }));
        });
    });

    it('announces the zoom level as it changes', async () => {
        await open();

        expect(screen.getByRole('status').textContent).toBe('Zoom 100%');
        click('Zoom in');
        expect(screen.getByRole('status').textContent).toBe('Zoom 150%');
    });

    it('keeps the focus on a button that reaches its limit', async () => {
        await open();
        const next = screen.getByRole('button', { name: 'Next image' });
        next.focus();

        fireEvent.click(next);
        fireEvent.click(next);

        expect(next.getAttribute('aria-disabled')).toBe('true');
        expect(document.activeElement).toBe(next);
    });

    it('zooms from the buttons and keys, and starts the next picture fitted', async () => {
        const dialog = await open();

        click('Zoom in');
        expect(dialog.textContent).toContain('150%');

        fireEvent.keyDown(dialog, { key: '-' });
        expect(dialog.textContent).toContain('100%');

        fireEvent.keyDown(dialog, { key: '+' });
        click('Next image');
        expect(dialog.textContent).toContain('100%');

        // Coming back does not bring the old zoom with it.
        click('Previous image');
        expect(dialog.textContent).toContain('100%');
    });

    it('leaves the browser zoom shortcuts alone', async () => {
        const dialog = await open();

        fireEvent.keyDown(dialog, { key: '+', ctrlKey: true });

        expect(dialog.textContent).toContain('100%');
    });

    it('stops the page from scrolling under the wheel', async () => {
        const dialog = await open();
        const wheel = new WheelEvent('wheel', { deltaY: -200, cancelable: true, bubbles: true });

        fireEvent(document.querySelector('[data-lightbox-stage]') as HTMLElement, wheel);

        expect(wheel.defaultPrevented).toBe(true);
        expect(dialog.textContent).not.toContain('100%');
    });

    it('says so when a picture cannot be loaded, and offers fresh ones', async () => {
        const onRetry = vi.fn<() => void>();
        const dialog = await open(onRetry);

        fireEvent.error(shown() as HTMLImageElement);
        expect(dialog.textContent).toContain('This image could not be loaded.');

        click('Reload photos');
        expect(onRetry).toHaveBeenCalledOnce();

        // The next picture is tried on its own merits.
        fireEvent.keyDown(dialog, { key: 'ArrowRight' });
        expect(shown()?.getAttribute('src')).toBe('/photo-2.webp');
    });

    it('closes on Escape and gives the focus back to what opened it', async () => {
        const dialog = await open();
        const opener = screen.getByRole('button', { name: 'View Photo 1', hidden: true });
        await waitFor(() => expect(dialog.contains(document.activeElement)).toBe(true));

        fireEvent.keyDown(document.activeElement ?? dialog, { key: 'Escape' });

        await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
        await waitFor(() => expect(document.activeElement).toBe(opener));
    });

    it('returns to the view button after a click on the picture itself', async () => {
        render(<Gallery />);
        const opener = screen.getByRole('button', { name: 'View Photo 2' });

        fireEvent.click(opener.parentElement as HTMLElement);
        const dialog = await screen.findByRole('dialog');
        expect(dialog.textContent).toContain('Image 2 of 3');
        await waitFor(() => expect(dialog.contains(document.activeElement)).toBe(true));

        fireEvent.keyDown(document.activeElement ?? dialog, { key: 'Escape' });

        await waitFor(() => expect(document.activeElement).toBe(opener));
    });

    it('has no structural accessibility violations', async () => {
        await open();

        expect(await a11yViolations(document.body)).toEqual([]);
    });
});
