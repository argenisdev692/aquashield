export const APP_NAME = 'AquaShield';

/**
 * Document title for every page (WCAG 2.4.2): page first, app second, so tabs,
 * history and screen readers lead with what differs.
 */
export function pageTitle(title: string): string {
    if (title === '') {
        return `${APP_NAME} Operations`;
    }

    return title.includes(APP_NAME) ? title : `${title} · ${APP_NAME}`;
}
