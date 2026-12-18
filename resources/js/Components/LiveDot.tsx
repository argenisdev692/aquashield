/**
 * LiveDot — the green status dot of the welcome screen, with two pulses on
 * arrival. Decorative: the text beside it carries the meaning.
 */
export default function LiveDot() {
    return (
        <span aria-hidden="true" className="relative flex size-2 shrink-0">
            <span className="absolute inline-flex size-full animate-[aq-pulse-ring_2.4s_ease-out_2] rounded-full bg-aq-success" />
            <span className="relative inline-flex size-2 rounded-full bg-aq-success" />
        </span>
    );
}
