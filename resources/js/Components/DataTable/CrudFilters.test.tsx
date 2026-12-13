// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CrudFilters from './CrudFilters';

afterEach(cleanup);

describe('CrudFilters while the table is loading', () => {
    it('keeps the trigger focusable, and does not open', () => {
        render(
            <CrudFilters
                defs={[{ key: 'state', label: 'State', type: 'text' }]}
                state={{ page: 1, perPage: 15, search: '', sort: null, filters: {} }}
                onChange={vi.fn<() => void>()}
                disabled
            />,
        );
        const trigger = screen.getByRole('button', { name: 'Filters' });

        fireEvent.mouseDown(trigger);
        fireEvent.click(trigger);

        expect(trigger.hasAttribute('disabled')).toBe(false);
        expect(trigger.getAttribute('aria-disabled')).toBe('true');
        expect(screen.queryByRole('textbox', { name: 'State' })).toBeNull();
    });
});
