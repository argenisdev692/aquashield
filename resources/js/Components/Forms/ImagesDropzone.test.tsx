// @vitest-environment jsdom
import { useState } from 'react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import ImagesDropzone from './ImagesDropzone';

/** The controlled field, the way a form uses it, with the file order made visible. */
function Harness({ maxFiles }: { maxFiles?: number }) {
    const [files, setFiles] = useState<File[]>([]);

    return (
        <>
            <ImagesDropzone
                label="Images"
                name="images"
                files={files}
                onFilesChange={setFiles}
                maxFiles={maxFiles}
            />
            <ol aria-label="Order sent">
                {files.map((file) => (
                    <li key={file.name}>{file.name}</li>
                ))}
            </ol>
        </>
    );
}

const png = (name: string): File => new File([new Uint8Array(8)], name, { type: 'image/png' });

const choose = (files: File[]): void => {
    const input = document.querySelector('input[type="file"]') as HTMLInputElement;

    fireEvent.change(input, { target: { files } });
};

const sent = (): string[] =>
    Array.from(screen.getByRole('list', { name: 'Order sent' }).querySelectorAll('li')).map(
        (item) => item.textContent ?? '',
    );

beforeEach(() => {
    // jsdom has no object URLs; the field mints one per file for its preview.
    vi.stubGlobal(
        'URL',
        Object.assign(URL, {
            createObjectURL: (file: File) => `blob:preview/${file.name}`,
            revokeObjectURL: vi.fn<(url: string) => void>(),
        }),
    );
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('ImagesDropzone', () => {
    it('previews every chosen image from a blob: URL, in the order chosen', () => {
        render(<Harness />);
        choose([png('a.png'), png('b.png')]);

        expect(screen.getByAltText('Preview 1').getAttribute('src')).toBe('blob:preview/a.png');
        expect(screen.getByAltText('Preview 2').getAttribute('src')).toBe('blob:preview/b.png');
        expect(sent()).toEqual(['a.png', 'b.png']);
    });

    it('reorders with the buttons and reports the new order of the files', () => {
        render(<Harness />);
        choose([png('a.png'), png('b.png'), png('c.png')]);

        fireEvent.click(screen.getByRole('button', { name: 'Move a.png later' }));

        expect(sent()).toEqual(['b.png', 'a.png', 'c.png']);
        expect(screen.getByAltText('Preview 1').getAttribute('src')).toBe('blob:preview/b.png');
    });

    it('removes one image and keeps the rest', () => {
        render(<Harness />);
        choose([png('a.png'), png('b.png')]);

        fireEvent.click(screen.getByRole('button', { name: 'Remove a.png' }));

        expect(sent()).toEqual(['b.png']);
    });

    it('stops at the maximum and says so', () => {
        render(<Harness maxFiles={2} />);
        choose([png('a.png'), png('b.png'), png('c.png')]);

        expect(sent()).toEqual(['a.png', 'b.png']);
        expect(screen.getByText('Maximum images reached')).toBeTruthy();
    });

    it('has no structural accessibility violations with previews on screen', async () => {
        const { container } = render(<Harness />);
        choose([png('a.png'), png('b.png')]);

        expect(await a11yViolations(container)).toEqual([]);
    });
});

describe('ImagesDropzone viewer', () => {
    it('opens a chosen file large before it is uploaded', async () => {
        const onFilesChange = vi.fn<(files: File[]) => void>();
        render(
            <ImagesDropzone
                label="Images"
                name="images"
                files={[new File(['x'], 'roof.png', { type: 'image/png' })]}
                onFilesChange={onFilesChange}
            />,
        );

        fireEvent.click(await screen.findByRole('button', { name: 'View roof.png' }));

        const dialog = await screen.findByRole('dialog');
        expect(dialog.textContent).toContain('Image 1 of 1');
        expect(onFilesChange).not.toHaveBeenCalled();
    });
});
