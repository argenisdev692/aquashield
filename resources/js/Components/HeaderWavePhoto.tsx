/**
 * The water photo behind the title of every app page on a light ground, tablet up
 * only. The dark theme draws `AqWaveBackground` instead: a pale photo would
 * glare on the navy. The fades live in `.aq-header-photo` (globals.css) and keep
 * the left side, where the title sits, close to white.
 */
export default function HeaderWavePhoto() {
    return (
        <img
            src="/img/header-wave.webp"
            alt=""
            width={1129}
            height={223}
            decoding="async"
            className="aq-header-photo -z-10 hidden md:block dark:md:hidden"
        />
    );
}
