import { describe, expect, it } from 'vitest';
import { HttpRequestError, NetworkError } from '@/lib/http';
import { MAX_QUERY_RETRIES, queryRetryDelay, shouldRetryQuery } from '@/lib/query-retry';
import { pageTitle } from '@/lib/page-title';

describe('shouldRetryQuery', () => {
    it('retries a dropped connection and a gateway failure', () => {
        expect(shouldRetryQuery(0, new NetworkError())).toBe(true);
        expect(shouldRetryQuery(1, new HttpRequestError('x', 503))).toBe(true);
    });

    it('never retries a refused request, a server bug or a timeout', () => {
        for (const status of [0, 401, 403, 404, 419, 422, 429, 500]) {
            expect(shouldRetryQuery(0, new HttpRequestError('x', status))).toBe(false);
        }
    });

    it('stops at the cap and backs off', () => {
        expect(shouldRetryQuery(MAX_QUERY_RETRIES, new NetworkError())).toBe(false);
        expect([0, 1, 10].map(queryRetryDelay)).toEqual([1_000, 2_000, 8_000]);
    });
});

describe('pageTitle', () => {
    it('appends the app name once and never leaves a title empty', () => {
        expect(pageTitle('Users')).toBe('Users · AquaShield');
        expect(pageTitle('AquaShield Operations')).toBe('AquaShield Operations');
        expect(pageTitle('')).toBe('AquaShield Operations');
    });
});
