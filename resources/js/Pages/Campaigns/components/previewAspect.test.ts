import { describe, expect, it } from 'vitest';
import { previewAspectClass } from './previewAspect';

describe('campaign preview aspect', () => {
    it('matches the campaign canvas instead of forcing landscape', () => {
        expect(previewAspectClass('9:16')).toBe('aspect-[9/16]');
        expect(previewAspectClass('1:1')).toBe('aspect-square');
        expect(previewAspectClass('16:9')).toBe('aspect-video');
    });

    it('falls back to landscape for an unknown value', () => {
        expect(previewAspectClass('')).toBe('aspect-video');
        expect(previewAspectClass('4:5')).toBe('aspect-video');
    });
});
