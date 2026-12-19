/**
 * The water behind the navy rail and drawer.
 *
 * The picture covers the whole rail, anchored at the bottom so the splash stays
 * in view at every height; `.aq-rail-veil` darkens the stretch behind the menu
 * rows so their labels stay legible (`.aq-rail-*` in globals.css). The empty
 * shore keeps a strip of open water between the menu and the account block, and
 * is dropped on a short screen, where the rows need the height. Render it between
 * the scrolling menu and the account block.
 */
export default function SidebarWater() {
    return (
        <>
            <img
                src="/img/sidebar-water.webp"
                alt=""
                width={400}
                height={1200}
                decoding="async"
                className="aq-rail-water -z-20"
            />
            <div aria-hidden="true" className="aq-rail-veil -z-10" />
            <div aria-hidden="true" className="aq-rail-shore" />
        </>
    );
}
