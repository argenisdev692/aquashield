// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import CountryPicker from './CountryPicker';

beforeAll(() => {
    // cmdk measures and scrolls its list; jsdom does neither.
    globalThis.ResizeObserver = class {
        observe(): void {}
        unobserve(): void {}
        disconnect(): void {}
    };
    Element.prototype.scrollIntoView = () => undefined;
});

afterEach(cleanup);

describe('CountryPicker', () => {
    it('names its search box', async () => {
        render(<CountryPicker value="US" onChange={vi.fn<() => void>()} />);

        fireEvent.click(screen.getByRole('button', { name: /^Country calling code/ }));

        expect(
            await screen.findByRole('combobox', {
                name: 'Search country by name, ISO code or calling code',
            }),
        ).toBeTruthy();
    });
});
