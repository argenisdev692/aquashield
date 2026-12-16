/**
 * A confirmation about the whole form, such as "a link is on its way". The
 * region stays mounted while it is empty: a live region that arrives already
 * filled is not reliably announced.
 */
export default function FormStatus({ message }: { message?: string | null }) {
    return (
        <p
            role="status"
            className={
                message
                    ? 'mb-4 rounded-md border border-aq-accent/40 bg-aq-accent/10 px-3 py-2.5 text-sm font-medium text-aq-ink'
                    : 'sr-only'
            }
        >
            {message}
        </p>
    );
}
