// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import PostContent from './PostContent';

afterEach(cleanup);

describe('PostContent', () => {
    it('renders the allowlisted stored markup as article structure', () => {
        render(
            <PostContent
                html={
                    '<h2>Water damage</h2><p>Body with <strong>bold</strong>.</p>' +
                    '<ul><li>One</li></ul><p><a href="https://example.com/guide">Guide</a></p>'
                }
            />,
        );

        expect(screen.getByRole('heading', { level: 2, name: 'Water damage' })).toBeTruthy();
        expect(screen.getByRole('list')).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Guide' }).getAttribute('href')).toBe(
            'https://example.com/guide',
        );
    });
});
