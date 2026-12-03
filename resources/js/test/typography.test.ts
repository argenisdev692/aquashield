import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

/**
 * Text floor. WCAG sets no minimum size, but 10-11px labels are hard to read,
 * and a `px` value ignores the reader's default font size. `text-xs` (0.75rem)
 * is the smallest size in the app.
 */
const ROOT = fileURLToPath(new URL('../', import.meta.url));
const TOO_SMALL = /text-\[(?:(?:[0-9]|1[01])(?:\.\d+)?px|0\.[0-6]\d*rem)\]/g;

describe('typography floor', () => {
    it('uses no text size below 0.75rem', () => {
        const offenders = readdirSync(ROOT, { recursive: true, encoding: 'utf8' })
            .filter((file) => file.endsWith('.tsx') && !file.endsWith('.test.tsx'))
            .flatMap((file) =>
                (readFileSync(join(ROOT, file), 'utf8').match(TOO_SMALL) ?? []).map(
                    (match) => `${file}: ${match}`,
                ),
            );

        expect(offenders).toEqual([]);
    });
});
