import { describe, expect, it } from 'vitest';
import { httpErrorCopy, NETWORK_ERROR_COPY } from './inertia-errors';

describe('httpErrorCopy', () => {
    it('explains the failures a write actually hits', () => {
        expect(httpErrorCopy(403)).toContain('permission');
        expect(httpErrorCopy(404)).toContain('no longer exists');
        expect(httpErrorCopy(419)).toContain('session expired');
        expect(httpErrorCopy(429)).toContain('Too many attempts');
        expect(httpErrorCopy(500)).toContain('server');
    });

    it('never leaks transport detail for an unmapped status', () => {
        expect(httpErrorCopy(418)).toBe('The action could not be completed. Try again.');
        expect(NETWORK_ERROR_COPY).toContain('connection');
    });
});
