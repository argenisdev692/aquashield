import { describe, expect, it } from 'vitest';

/** `vite.config.js` declares these side-effect free, so they may only re-export. */
const barrels = import.meta.glob<string>(['./Forms/index.ts', './DataTable/index.ts'], {
    query: '?raw',
    import: 'default',
    eager: true,
});

const RE_EXPORT = /export\s+(type\s+)?\{[^}]*\}\s+from\s+'\.\/[^']+';/g;
const COMMENT = /\/\*[\s\S]*?\*\/|\/\/.*$/gm;

describe('kit barrels', () => {
    it('finds both', () => {
        expect(Object.keys(barrels)).toHaveLength(2);
    });

    it.each(Object.entries(barrels))('%s holds re-exports and nothing else', (_path, source) => {
        expect(source.replace(COMMENT, '').replace(RE_EXPORT, '').trim()).toBe('');
    });
});
