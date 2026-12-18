// @vitest-environment jsdom
import { cleanup, render } from '@testing-library/react';
import { BufferGeometry } from 'three';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import BrandMarkParticles from './BrandMarkParticles';

vi.mock('@react-three/fiber', () => ({ useFrame: vi.fn<() => void>() }));

/* An image already in cache: it has loaded as soon as it gets a source. */
class CachedImage {
    naturalWidth = 4;
    naturalHeight = 4;
    onload: (() => void) | null = null;

    set src(_source: string) {
        this.onload?.();
    }

    decode(): Promise<void> {
        return Promise.resolve();
    }
}

/* jsdom paints nothing, so the logo is a solid 4×4 square. */
const context = {
    drawImage: () => {},
    fillRect: () => {},
    createRadialGradient: () => ({ addColorStop: () => {} }),
    getImageData: () => ({ data: new Uint8ClampedArray(4 * 4 * 4).fill(255) }),
};

describe('BrandMarkParticles', () => {
    beforeEach(() => {
        vi.stubGlobal('Image', CachedImage);
        vi.stubGlobal('getComputedStyle', () => ({ getPropertyValue: () => '#00b5e2' }));
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(
            context as unknown as ReturnType<HTMLCanvasElement['getContext']>,
        );
        /* `<primitive>` belongs to the R3F renderer, which this test replaces. */
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('builds the shield even when the image loads at once', () => {
        const ready = vi.fn<() => void>();

        render(<BrandMarkParticles onReady={ready} />);

        expect(ready).toHaveBeenCalledOnce();
    });

    it('releases its geometry when it unmounts', () => {
        const dispose = vi.spyOn(BufferGeometry.prototype, 'dispose');

        render(<BrandMarkParticles />).unmount();

        expect(dispose).toHaveBeenCalledOnce();
    });
});
