// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';

const { editor, options } = vi.hoisted(() => {
    const editor = {
        state: { doc: { textContent: '   ' } },
        getText: () => '   ',
        getHTML: () => '<p>   </p>',
        setEditable: vi.fn<() => void>(),
        commands: { setContent: vi.fn<() => void>() },
        isActive: () => false,
        getAttributes: () => ({}),
        can: () => ({ undo: () => false, redo: () => false }),
    };

    return {
        editor,
        options: {
            current: null as {
                onUpdate?: (event: { editor: typeof editor }) => void;
            } | null,
        },
    };
});

vi.mock('@tiptap/starter-kit', () => ({
    default: { configure: () => ({}) },
}));
vi.mock('@tiptap/react', () => ({
    EditorContent: () => <div />,
    useEditor: (nextOptions: { onUpdate?: (event: { editor: typeof editor }) => void }) => {
        options.current = nextOptions;

        return editor;
    },
    useEditorState: ({ selector }: { selector: (context: { editor: typeof editor }) => unknown }) =>
        selector({ editor }),
}));

import RichTextEditor from './RichTextEditor';

afterEach(cleanup);

describe('RichTextEditor content contract', () => {
    it('normalizes whitespace-only documents to an empty form value', () => {
        const onChange = vi.fn<(value: string) => void>();
        render(<RichTextEditor value="<p>   </p>" onChange={onChange} />);

        options.current?.onUpdate?.({ editor });

        expect(onChange).toHaveBeenCalledWith('');
    });
});
