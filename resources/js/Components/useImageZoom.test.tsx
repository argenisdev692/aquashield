// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { MAX_ZOOM, useImageZoom } from './useImageZoom';

interface Natural {
    width: number;
    height: number;
}

const onSwipe = vi.fn<(step: -1 | 1) => void>();

/* A 400 x 300 stage at the corner of the page: its centre is (200, 150). */
function Stage() {
    const zoom = useImageZoom('/photo.webp', { onSwipe });

    return (
        <>
            <div data-testid="stage" ref={zoom.stageRef} {...zoom.gestures}>
                <img ref={zoom.imageRef} alt="" />
            </div>
            <output>{zoom.transform}</output>
            <button type="button" onClick={zoom.zoomIn}>
                in
            </button>
            <button type="button" onClick={zoom.zoomOut}>
                out
            </button>
            <button type="button" onClick={() => zoom.handleKey('ArrowLeft')}>
                left
            </button>
        </>
    );
}

/** jsdom has no layout, so the sizes the hook measures are set on the nodes. */
const setup = (natural: Natural = { width: 800, height: 600 }): HTMLElement => {
    render(<Stage />);

    const stage = screen.getByTestId('stage');
    stage.getBoundingClientRect = () => new DOMRect(0, 0, 400, 300);
    Object.defineProperties(stage.querySelector('img') as HTMLImageElement, {
        naturalWidth: { value: natural.width },
        naturalHeight: { value: natural.height },
    });

    return stage;
};

const transform = (): string => screen.getByRole('status').textContent ?? '';
const click = (name: string): void => {
    fireEvent.click(screen.getByRole('button', { name }));
};

const pointer = (clientX: number, clientY: number, pointerId = 1, pointerType = 'mouse') => ({
    clientX,
    clientY,
    pointerId,
    pointerType,
    button: 0,
});

afterEach(() => {
    cleanup();
    vi.clearAllMocks();
});

describe('useImageZoom', () => {
    it('stays between the fitted size and the maximum', () => {
        setup();

        click('out');
        expect(transform()).toContain('scale(1)');

        for (let press = 0; press < 10; press += 1) {
            click('in');
        }

        expect(transform()).toContain(`scale(${MAX_ZOOM})`);
    });

    it('lands exactly on the fitted size after zooming in and out', () => {
        setup();

        click('in');
        click('in');
        click('out');
        click('out');

        expect(transform()).toBe('translate3d(0px, 0px, 0) scale(1)');
    });

    it('keeps the double-clicked spot under the pointer, and undoes on the next one', () => {
        const stage = setup();

        fireEvent.doubleClick(stage, { clientX: 300, clientY: 150 });
        expect(transform()).toBe('translate3d(-150px, 0px, 0) scale(2.5)');

        fireEvent.doubleClick(stage, { clientX: 300, clientY: 150 });
        expect(transform()).toBe('translate3d(0px, 0px, 0) scale(1)');
    });

    it('drags a zoomed picture no further than its edge', () => {
        const stage = setup();
        click('in');

        fireEvent.pointerDown(stage, pointer(200, 150));
        fireEvent.pointerMove(stage, pointer(900, 150));
        fireEvent.pointerUp(stage, pointer(900, 150));

        expect(transform()).toBe('translate3d(100px, 0px, 0) scale(1.5)');
    });

    it('does not slide a narrow picture sideways into the empty stage', () => {
        setup({ width: 100, height: 300 });

        click('in');
        click('left');

        expect(transform()).toBe('translate3d(0px, 0px, 0) scale(1.5)');
    });

    it('centres the tapped spot, so panning needs no drag', () => {
        const stage = setup();
        click('in');

        fireEvent.pointerDown(stage, pointer(260, 150));
        fireEvent.pointerUp(stage, pointer(260, 150));

        expect(transform()).toBe('translate3d(-60px, 0px, 0) scale(1.5)');
    });

    it('zooms with two fingers', () => {
        const stage = setup();

        fireEvent.pointerDown(stage, pointer(150, 150, 1, 'touch'));
        fireEvent.pointerDown(stage, pointer(250, 150, 2, 'touch'));
        fireEvent.pointerMove(stage, pointer(350, 150, 2, 'touch'));
        fireEvent.pointerUp(stage, pointer(350, 150, 2, 'touch'));
        fireEvent.pointerUp(stage, pointer(150, 150, 1, 'touch'));

        expect(transform()).toContain('scale(2)');
        expect(onSwipe).not.toHaveBeenCalled();
    });

    it('reports a swipe of a finger on a fitted picture, never of a mouse', () => {
        const stage = setup();

        fireEvent.pointerDown(stage, pointer(300, 150, 1, 'touch'));
        fireEvent.pointerUp(stage, pointer(100, 160, 1, 'touch'));
        fireEvent.pointerDown(stage, pointer(300, 150));
        fireEvent.pointerUp(stage, pointer(100, 160));

        expect(onSwipe.mock.calls).toEqual([[1]]);
    });
});
