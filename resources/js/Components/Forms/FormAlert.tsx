/**
 * One message about the whole form, such as refused credentials or an expired
 * invitation: nothing a single field could own. It stays until the user acts,
 * and `useFocusFirstInvalid` can move focus to it.
 */
export default function FormAlert({ message }: { message?: string | null }) {
    if (!message) {
        return null;
    }

    return (
        <p
            data-form-alert
            role="alert"
            tabIndex={-1}
            className="rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2.5 text-sm font-medium text-aq-danger-strong transition-shadow duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
        >
            {message}
        </p>
    );
}
