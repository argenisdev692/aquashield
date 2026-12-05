/**
 * A value that is not set. The dash is decoration: a screen reader skips or
 * mispronounces it, so it hears words instead.
 */
export default function NotSet() {
    return (
        <>
            <span aria-hidden="true">—</span>
            <span className="sr-only">Not set</span>
        </>
    );
}
