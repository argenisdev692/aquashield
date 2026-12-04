import { EditorContent, useEditor, useEditorState, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    Heading2,
    Heading3,
    Italic,
    Link2,
    List,
    ListOrdered,
    Pilcrow,
    Quote,
    Redo2,
    RemoveFormatting,
    Undo2,
    Unlink,
} from 'lucide-react';
import { useEffect, useId, useMemo, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverDescription,
    PopoverHeader,
    PopoverTitle,
    PopoverTrigger,
} from '@/Components/ui/popover';
import { cn } from '@/lib/utils';

interface RichTextEditorProps {
    value: string;
    onChange?: (value: string) => void;
    onBlur?: () => void;
    readOnly?: boolean;
    disabled?: boolean;
    id?: string;
    name?: string;
    required?: boolean;
    ariaLabel?: string;
    /** Id of the visible label text, for a control a `<label for>` cannot bind to. */
    labelledBy?: string;
    describedBy?: string;
    invalid?: boolean;
    placeholder?: string;
    className?: string;
}

function isSafeLink(value: string): boolean {
    if (
        value === '' ||
        value.startsWith('//') ||
        value.includes('\\') ||
        value.split('').some((character) => character.charCodeAt(0) <= 32)
    ) {
        return false;
    }

    try {
        const url = new URL(value, window.location.origin);

        return url.protocol === 'http:' || url.protocol === 'https:' || url.protocol === 'mailto:';
    } catch {
        return false;
    }
}

export default function RichTextEditor({
    value,
    onChange,
    onBlur,
    readOnly = false,
    disabled = false,
    id,
    name,
    required = false,
    ariaLabel = 'Post content',
    labelledBy,
    describedBy,
    invalid = false,
    placeholder = 'Start writing your post…',
    className,
}: RichTextEditorProps) {
    const uid = useId();
    const editorId = id ?? `post-content-${uid}`;
    const editable = !readOnly && !disabled;
    // The value seeds the editor. User edits flow outward through onChange;
    // echoing the same HTML back as `content` would make Tiptap reapply options
    // on every keystroke even though it already rendered the transaction.
    const [initialContent] = useState(value);
    const onBlurRef = useRef(onBlur);
    const extensions = useMemo(
        () => [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                code: false,
                codeBlock: false,
                horizontalRule: false,
                strike: false,
                underline: false,
                link: {
                    openOnClick: false,
                    protocols: [],
                },
            }),
        ],
        [],
    );
    const editorProps = useMemo(
        () => ({
            attributes: {
                id: editorId,
                ...(name ? { name } : {}),
                /*
                 * A rich-text control is a textbox only while it is editable.
                 * The read-only contract is a document, not a form field: an
                 * article body must not be announced as "edit text, multiline".
                 */
                ...(editable
                    ? {
                          role: 'textbox',
                          'aria-multiline': 'true',
                          'aria-required': required ? 'true' : 'false',
                          'aria-invalid': invalid ? 'true' : 'false',
                      }
                    : { role: 'document' }),
                /*
                 * `aria-labelledby` wins over `aria-label` and is the only way to
                 * bind a visible FieldShell label to a non-labelable element
                 * (`<label for>` on a contenteditable div is inert).
                 */
                ...(labelledBy !== undefined
                    ? { 'aria-labelledby': labelledBy }
                    : { 'aria-label': ariaLabel }),
                ...(describedBy ? { 'aria-describedby': describedBy } : {}),
            },
            handleDOMEvents: {
                blur: () => {
                    onBlurRef.current?.();

                    return false;
                },
            },
        }),
        [editorId, name, required, ariaLabel, labelledBy, describedBy, invalid, editable],
    );
    const editor = useEditor({
        immediatelyRender: true,
        shouldRerenderOnTransaction: false,
        editable,
        content: initialContent,
        extensions,
        editorProps,
        onUpdate: ({ editor: currentEditor }) => {
            if (!editable) {
                return;
            }

            const text = currentEditor.getText().trim();
            onChange?.(text === '' ? '' : currentEditor.getHTML());
        },
    });

    useEffect(() => {
        onBlurRef.current = onBlur;
    }, [onBlur]);

    useEffect(() => {
        editor.setEditable(editable, false);
    }, [editor, editable]);

    // A value set from outside (an applied AI draft) must appear in the editor.
    useEffect(() => {
        const current = editor.getText().trim() === '' ? '' : editor.getHTML();

        if (value !== current) {
            editor.commands.setContent(value, { emitUpdate: false });
        }
    }, [editor, value]);

    const editorDoc = useEditorState({
        editor,
        selector: ({ editor: currentEditor }) => currentEditor.state.doc,
        equalityFn: (previous, next) => previous === next,
    });
    const text = useMemo(() => editorDoc.textContent.trim(), [editorDoc]);
    const words = useMemo(() => (text === '' ? 0 : text.split(/\s+/).length), [text]);

    return (
        <div
            className={cn(
                'post-editor__surface min-w-0 overflow-hidden rounded-xl border',
                invalid && 'border-aq-danger',
                className,
            )}
            data-invalid={invalid ? 'true' : 'false'}
        >
            {!readOnly ? <EditorToolbar editor={editor} disabled={disabled} /> : null}
            <div className="post-editor__content relative min-w-0">
                {!readOnly && text === '' ? (
                    <span
                        aria-hidden="true"
                        className="pointer-events-none absolute top-5 left-5 text-surface-400 sm:top-8 sm:left-8 dark:text-surface-500"
                    >
                        {placeholder}
                    </span>
                ) : null}
                <EditorContent
                    editor={editor}
                    className={cn(
                        'post-editor__editor min-w-0',
                        readOnly && 'post-editor__editor--preview',
                    )}
                />
            </div>
            {!readOnly ? (
                <div className="flex items-center justify-between gap-3 border-t border-aq-shell-line px-4 py-2 text-xs text-surface-500 dark:text-surface-300 sm:px-6">
                    <span>
                        {words} {words === 1 ? 'word' : 'words'}
                    </span>
                    <span>
                        {words === 0
                            ? '0 min read'
                            : `${Math.max(1, Math.ceil(words / 200))} min read`}
                    </span>
                </div>
            ) : null}
        </div>
    );
}

function EditorToolbar({ editor, disabled }: { editor: Editor; disabled: boolean }) {
    const state = useEditorState({
        editor,
        selector: ({ editor: currentEditor }) => ({
            paragraph: currentEditor.isActive('paragraph'),
            heading2: currentEditor.isActive('heading', { level: 2 }),
            heading3: currentEditor.isActive('heading', { level: 3 }),
            bold: currentEditor.isActive('bold'),
            italic: currentEditor.isActive('italic'),
            bulletList: currentEditor.isActive('bulletList'),
            orderedList: currentEditor.isActive('orderedList'),
            blockquote: currentEditor.isActive('blockquote'),
            link: currentEditor.isActive('link'),
            linkHref:
                typeof currentEditor.getAttributes('link').href === 'string'
                    ? currentEditor.getAttributes('link').href
                    : '',
            canUndo: currentEditor.can().undo(),
            canRedo: currentEditor.can().redo(),
        }),
    });
    const [linkOpen, setLinkOpen] = useState(false);
    const [href, setHref] = useState('');
    const [linkError, setLinkError] = useState<string | null>(null);
    const linkId = useId();

    const applyLink = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        event.stopPropagation();
        const nextHref = href.trim();

        if (!isSafeLink(nextHref)) {
            setLinkError('Use an http, https, mailto or relative link.');
            return;
        }

        editor.chain().focus().extendMarkRange('link').setLink({ href: nextHref }).run();
        setLinkOpen(false);
        setLinkError(null);
    };

    return (
        <div
            role="toolbar"
            aria-label="Text formatting"
            className="sticky top-16 z-20 flex items-center gap-1 overflow-x-auto border-b border-aq-shell-line bg-surface-0/95 px-2 py-2 backdrop-blur dark:bg-surface-900/95"
        >
            <div className="flex shrink-0 items-center gap-0.5">
                <ToolbarButton
                    label="Undo"
                    disabled={disabled || !state.canUndo}
                    onClick={() => editor.chain().focus().undo().run()}
                >
                    <Undo2 aria-hidden="true" />
                </ToolbarButton>
                <ToolbarButton
                    label="Redo"
                    disabled={disabled || !state.canRedo}
                    onClick={() => editor.chain().focus().redo().run()}
                >
                    <Redo2 aria-hidden="true" />
                </ToolbarButton>
            </div>

            <ToolbarDivider />

            <div className="flex shrink-0 items-center gap-0.5">
                <ToolbarButton
                    label="Paragraph"
                    active={state.paragraph}
                    disabled={disabled}
                    onClick={() => editor.chain().focus().setParagraph().run()}
                >
                    <Pilcrow aria-hidden="true" />
                </ToolbarButton>
                <ToolbarButton
                    label="Heading 2"
                    active={state.heading2}
                    disabled={disabled}
                    onClick={() => editor.chain().focus().toggleHeading({ level: 2 }).run()}
                >
                    <Heading2 aria-hidden="true" />
                </ToolbarButton>
                <ToolbarButton
                    label="Heading 3"
                    active={state.heading3}
                    disabled={disabled}
                    onClick={() => editor.chain().focus().toggleHeading({ level: 3 }).run()}
                >
                    <Heading3 aria-hidden="true" />
                </ToolbarButton>
            </div>

            <ToolbarDivider />

            <div className="flex shrink-0 items-center gap-0.5">
                <ToolbarButton
                    label="Bold"
                    active={state.bold}
                    disabled={disabled}
                    onClick={() => editor.chain().focus().toggleBold().run()}
                >
                    <Bold aria-hidden="true" />
                </ToolbarButton>
                <ToolbarButton
                    label="Italic"
                    active={state.italic}
                    disabled={disabled}
                    onClick={() => editor.chain().focus().toggleItalic().run()}
                >
                    <Italic aria-hidden="true" />
                </ToolbarButton>
                <Popover
                    open={linkOpen}
                    onOpenChange={(open) => {
                        if (open) {
                            setHref(state.linkHref);
                            setLinkError(null);
                        }

                        setLinkOpen(open);
                    }}
                >
                    <PopoverTrigger
                        render={
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                aria-label="Add or edit link"
                                aria-pressed={state.link}
                                disabled={disabled}
                                className={cn(state.link && 'bg-aq-accent/10 text-aq-accent-text')}
                            />
                        }
                    >
                        <Link2 aria-hidden="true" />
                    </PopoverTrigger>
                    <PopoverContent align="start" className="w-80">
                        <PopoverHeader>
                            <PopoverTitle>{state.link ? 'Edit link' : 'Add link'}</PopoverTitle>
                            <PopoverDescription>
                                Select text in the editor, then add its destination.
                            </PopoverDescription>
                        </PopoverHeader>
                        <form onSubmit={applyLink} className="flex flex-col gap-3">
                            <div className="flex flex-col gap-1.5">
                                <label htmlFor={linkId} className="text-xs font-medium">
                                    URL
                                </label>
                                <Input
                                    id={linkId}
                                    value={href}
                                    onChange={(event) => {
                                        setHref(event.target.value);
                                        setLinkError(null);
                                    }}
                                    placeholder="https://example.com"
                                    autoComplete="url"
                                    autoFocus
                                    aria-invalid={linkError ? true : undefined}
                                    aria-describedby={linkError ? `${linkId}-error` : undefined}
                                />
                                {linkError ? (
                                    <p
                                        id={`${linkId}-error`}
                                        role="alert"
                                        className="text-xs text-aq-danger-strong"
                                    >
                                        {linkError}
                                    </p>
                                ) : null}
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                {state.link ? (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => {
                                            editor.chain().focus().unsetLink().run();
                                            setLinkOpen(false);
                                        }}
                                    >
                                        <Unlink aria-hidden="true" />
                                        Remove
                                    </Button>
                                ) : (
                                    <span />
                                )}
                                <Button type="submit" size="sm">
                                    Apply link
                                </Button>
                            </div>
                        </form>
                    </PopoverContent>
                </Popover>
            </div>

            <ToolbarDivider />

            <div className="flex shrink-0 items-center gap-0.5">
                <ToolbarButton
                    label="Bullet list"
                    active={state.bulletList}
                    disabled={disabled}
                    onClick={() => editor.chain().focus().toggleBulletList().run()}
                >
                    <List aria-hidden="true" />
                </ToolbarButton>
                <ToolbarButton
                    label="Numbered list"
                    active={state.orderedList}
                    disabled={disabled}
                    onClick={() => editor.chain().focus().toggleOrderedList().run()}
                >
                    <ListOrdered aria-hidden="true" />
                </ToolbarButton>
                <ToolbarButton
                    label="Blockquote"
                    active={state.blockquote}
                    disabled={disabled}
                    onClick={() => editor.chain().focus().toggleBlockquote().run()}
                >
                    <Quote aria-hidden="true" />
                </ToolbarButton>
                <ToolbarButton
                    label="Clear formatting"
                    disabled={disabled}
                    onClick={() => editor.chain().focus().unsetAllMarks().clearNodes().run()}
                >
                    <RemoveFormatting aria-hidden="true" />
                </ToolbarButton>
            </div>
        </div>
    );
}

function ToolbarButton({
    label,
    active,
    disabled = false,
    onClick,
    children,
}: {
    label: string;
    active?: boolean;
    disabled?: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="icon-sm"
            aria-label={label}
            title={label}
            aria-pressed={active}
            disabled={disabled}
            onClick={onClick}
            className={cn(active && 'bg-aq-accent/10 text-aq-accent-text')}
        >
            {children}
        </Button>
    );
}

function ToolbarDivider() {
    return <span className="mx-1 h-5 w-px shrink-0 bg-aq-shell-line" aria-hidden="true" />;
}
