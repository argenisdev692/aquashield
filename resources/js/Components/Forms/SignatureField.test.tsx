// @vitest-environment jsdom
import { cleanup, render } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SignatureField from './SignatureField';

// jsdom has no canvas; the pad is the library's, so only its contract is stood in for.
vi.mock('signature_pad', () => ({
    default: class {
        addEventListener = (): void => undefined;
        removeEventListener = (): void => undefined;
        isEmpty = (): boolean => true;
        toDataURL = (): string => 'data:image/png;base64,AAAA';
        toData = (): unknown[] => [];
        fromData = (): void => undefined;
        fromDataURL = (): Promise<void> => Promise.resolve();
        clear = (): void => undefined;
        on = (): void => undefined;
        off = (): void => undefined;
    },
}));

class QuietResizeObserver {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
}

describe('SignatureField', () => {
    beforeEach(() => {
        vi.stubGlobal('ResizeObserver', QuietResizeObserver);
        // The sign screen's pad: about 830 by 192 CSS pixels.
        vi.spyOn(HTMLCanvasElement.prototype, 'getBoundingClientRect').mockReturnValue({
            width: 830,
            height: 192,
        } as DOMRect);
    });

    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    const draw = (ratio: number): HTMLCanvasElement => {
        vi.stubGlobal('devicePixelRatio', ratio);

        const { container } = render(
            <SignatureField label="Signature" name="signature" value={null} onChange={() => {}} />,
        );

        return container.querySelector('canvas') as HTMLCanvasElement;
    };

    it('draws a dense screen at no more than two pixels per CSS pixel', () => {
        const canvas = draw(3);

        // A picture over 2400 pixels wide is refused by the server that signs with it.
        expect(canvas.width).toBe(1660);
        expect(canvas.height).toBe(384);
        expect(canvas.width).toBeLessThanOrEqual(2400);
    });

    it('still draws a plain screen at its own ratio', () => {
        const canvas = draw(1);

        expect(canvas.width).toBe(830);
        expect(canvas.height).toBe(192);
    });
});
