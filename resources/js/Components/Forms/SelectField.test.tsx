// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import { focusFieldByName } from '@/lib/forms';
import SelectField from './SelectField';

afterEach(cleanup);

describe('SelectField', () => {
    it('associates the visible label and error focus with the real trigger', () => {
        render(
            <SelectField
                label="Status"
                name="status"
                value="draft"
                onChange={vi.fn<(value: string | null) => void>()}
                options={[
                    { value: 'draft', label: 'Draft' },
                    { value: 'published', label: 'Published' },
                ]}
            />,
        );
        const trigger = screen.getByLabelText('Status');

        expect(trigger.getAttribute('data-field')).toBe('status');
        focusFieldByName('status');
        expect(document.activeElement).toBe(trigger);
    });
});
