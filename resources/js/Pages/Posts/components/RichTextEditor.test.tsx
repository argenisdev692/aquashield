// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import RichTextEditor from './RichTextEditor';

afterEach(cleanup);

describe('RichTextEditor', () => {
    it('hydrates existing HTML without marking the form dirty', () => {
        const onChange = vi.fn<(value: string) => void>();

        render(<RichTextEditor value="<p>Existing body</p>" onChange={onChange} />);

        expect(screen.getByRole('textbox', { name: 'Post content' }).textContent).toContain(
            'Existing body',
        );
        expect(screen.getByRole('toolbar', { name: 'Text formatting' })).toBeTruthy();
        expect(onChange).not.toHaveBeenCalled();
    });

    it('emits sanitized-shape HTML when a formatting command changes the document', () => {
        const onChange = vi.fn<(value: string) => void>();

        render(<RichTextEditor value="<p>Existing body</p>" onChange={onChange} />);
        fireEvent.click(screen.getByRole('button', { name: 'Heading 2' }));

        expect(onChange).toHaveBeenCalled();
        expect(onChange.mock.calls.at(-1)?.[0]).toContain('<h2>Existing body</h2>');
    });

    it('exposes the form name and required state for focus and assistive technology', () => {
        render(<RichTextEditor value="<p>Body</p>" name="content" required />);
        const textbox = screen.getByRole('textbox', { name: 'Post content' });

        expect(textbox.getAttribute('name')).toBe('content');
        expect(textbox.getAttribute('aria-required')).toBe('true');
    });

    it.each(['javascript:alert(1)', '//evil.example', '/\\evil.example', 'java\nscript:alert(1)'])(
        'rejects an unsafe link target: %s',
        (href) => {
            const onChange = vi.fn<(value: string) => void>();

            render(<RichTextEditor value="<p>Existing body</p>" onChange={onChange} />);
            fireEvent.click(screen.getByRole('button', { name: 'Add or edit link' }));
            fireEvent.change(screen.getByLabelText('URL'), { target: { value: href } });
            fireEvent.click(screen.getByRole('button', { name: 'Apply link' }));

            expect(screen.getByRole('alert').textContent).toContain('Use an http');
            expect(onChange).not.toHaveBeenCalled();
        },
    );

    it.each(['https://example.com', 'mailto:team@example.com', '/guide'])(
        'accepts a safe link target: %s',
        (href) => {
            render(<RichTextEditor value="<p>Existing body</p>" />);
            fireEvent.click(screen.getByRole('button', { name: 'Add or edit link' }));
            fireEvent.change(screen.getByLabelText('URL'), { target: { value: href } });
            fireEvent.click(screen.getByRole('button', { name: 'Apply link' }));

            expect(screen.queryByRole('alert')).toBeNull();
            expect(screen.queryByText('Add link')).toBeNull();
        },
    );

    it('does not bubble the portaled link form into the parent post form', () => {
        const onSubmit = vi.fn<() => void>();

        render(
            <form onSubmit={onSubmit}>
                <RichTextEditor value="<p>Existing body</p>" />
            </form>,
        );
        fireEvent.click(screen.getByRole('button', { name: 'Add or edit link' }));
        fireEvent.change(screen.getByLabelText('URL'), {
            target: { value: 'https://example.com' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Apply link' }));

        expect(onSubmit).not.toHaveBeenCalled();
    });

    it('renders a read-only article as a document, not a form control', () => {
        render(<RichTextEditor value="<h2>Published heading</h2><p>Body</p>" readOnly />);

        expect(screen.queryByRole('toolbar')).toBeNull();
        expect(screen.queryByRole('textbox')).toBeNull();

        const article = screen.getByRole('document', { name: 'Post content' });

        expect(article.getAttribute('contenteditable')).toBe('false');
        expect(article.textContent).toContain('Published heading');
    });

    it('takes its accessible name from the visible label when one is provided', () => {
        render(
            <>
                <span id="content-label">Content</span>
                <RichTextEditor value="<p>Body</p>" labelledBy="content-label" />
            </>,
        );

        expect(screen.getByRole('textbox', { name: 'Content' })).toBeTruthy();
    });
});
