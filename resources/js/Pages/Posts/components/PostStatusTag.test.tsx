// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import PostStatusTag from './PostStatusTag';

afterEach(cleanup);

describe('PostStatusTag', () => {
    it.each([
        ['draft', 'Draft'],
        ['scheduled', 'Scheduled'],
        ['published', 'Published'],
    ])('labels the %s lifecycle', (status, label) => {
        render(<PostStatusTag status={status} />);

        expect(screen.getByText(label)).toBeTruthy();
    });

    it('shows a soft-deleted record as deleted regardless of its status', () => {
        render(<PostStatusTag status="published" deleted />);

        expect(screen.getByText('Deleted')).toBeTruthy();
    });

    it('shows an unknown status as itself instead of claiming Draft', () => {
        render(<PostStatusTag status="archived" />);

        expect(screen.getByText('archived')).toBeTruthy();
        expect(screen.queryByText('Draft')).toBeNull();
    });
});
