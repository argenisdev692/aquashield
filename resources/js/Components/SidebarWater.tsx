/**
 * The water at the foot of the navy rail and drawer.
 *
 * The picture is pinned to the bottom; the empty block keeps that stretch free of
 * menu rows, so a label never sits on the bright splash. Both are dropped on a
 * short screen, where the rows need the height (`.aq-rail-*` in globals.css).
 * Render it between the scrolling menu and the account block.
 */
export default function SidebarWater() {
    return (
        <>
            <img
                src="/img/sidebar-water.webp"
                alt=""
                width={400}
                height={540}
                decoding="async"
                className="aq-rail-water -z-10"
            />
            <div aria-hidden="true" className="aq-rail-shore" />
        </>
    );
}
