import { cn } from '@/lib/utils';

interface PostContentProps {
    /**
     * Stored post HTML. It is sanitized before it reaches the database — see the
     * contract below. Never pass a value that came straight from a request.
     */
    html: string;
    className?: string;
}

/**
 * Read-only renderer for a stored post body.
 *
 * This is the only `dangerouslySetInnerHTML` sink in the application, and it is
 * safe by contract rather than by call-site discipline:
 *
 * - every manual and AI-generated body is rewritten by
 *   `Modules\Post\Infrastructure\Ai\DomPostContentSanitizer` before it is
 *   stored (`CreatePostHandler` / `UpdatePostHandler` both call the port), which
 *   keeps only `p, h2, h3, ul, ol, li, strong, em, blockquote, a[href], br` and
 *   drops every other element and attribute, including unsafe `href` schemes;
 * - `tests/Architecture/FrontendBoundariesTest.php` pins this file as the single
 *   sink, and `tests/Feature/SecurityHeadersTest.php` pins the production CSP
 *   that would still refuse an injected inline script.
 *
 * Rendering the body through ProseMirror instead (as this module used to) cost
 * a 412 kB editor chunk on a read-only page and exposed prose as a textbox.
 * Never widen this contract: an unsanitized `html` prop is an XSS.
 */
export default function PostContent({ html, className }: PostContentProps) {
    return (
        <div
            className={cn('post-content', className)}
            // Server-sanitized allowlist, see the docblock above.
            dangerouslySetInnerHTML={{ __html: html }}
        />
    );
}
