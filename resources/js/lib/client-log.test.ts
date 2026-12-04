// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { reportClientError } from '@/lib/client-log';

const fetchMock = vi.fn<typeof fetch>();

beforeEach(() => {
    fetchMock.mockReset().mockResolvedValue(new Response(null, { status: 204 }));
    vi.stubGlobal('fetch', fetchMock);
});

afterEach(() => {
    vi.unstubAllGlobals();
});

describe('reportClientError', () => {
    it('sends identifiers only, never the message or the stack', () => {
        window.history.replaceState({}, '', '/leads?email=jane@example.com');
        const error = new TypeError('jane@example.com is invalid');
        error.stack =
            'TypeError: jane@example.com\n at x (https://app.test/build/app-Ab12.js:1:20)';

        reportClientError('render', error);

        const body = String(fetchMock.mock.calls[0]?.[1]?.body);
        expect(JSON.parse(body)).toEqual({
            kind: 'render',
            name: 'TypeError',
            path: '/leads',
            info: null,
            source: 'app-Ab12.js:1:20',
        });
        expect(body).not.toContain('jane');
    });

    it('reports the same failure once', () => {
        reportClientError('script', new RangeError('first'), 'once only');
        reportClientError('script', new RangeError('second'), 'once only');

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
});
