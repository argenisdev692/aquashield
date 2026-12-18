/**
 * Rules for a colour a user stored on a record (`claim_status.background_color`).
 * It is data, not a UI token, so it can be any `#RRGGBB`.
 */

export const HEX_COLOR = /^#[0-9A-Fa-f]{6}$/;

/** What `<input type="color">` shows while there is no colour: it cannot be empty. */
export const EMPTY_PICKER_COLOR = '#000000';

/** Shapes typed or pasted text into `#RRGGBB`, upper-cased as the server stores it. */
export const formatHexInput = (typed: string): string => {
    const digits = typed
        .replace(/[^0-9a-f]/gi, '')
        .slice(0, 6)
        .toUpperCase();

    return digits === '' && !typed.startsWith('#') ? '' : `#${digits}`;
};

/** WCAG 2.2 relative luminance of a `#RRGGBB` colour. */
export const relativeLuminance = (hex: string): number => {
    const channel = (start: number): number => {
        const value = Number.parseInt(hex.slice(start, start + 2), 16) / 255;

        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    };

    return 0.2126 * channel(1) + 0.7152 * channel(3) + 0.0722 * channel(5);
};

/**
 * White or black text, whichever contrasts more with the fill. The better of the
 * two is at least 4.58:1 on every colour, so a record's label is always legible.
 */
export const readableInk = (hex: string): 'light' | 'dark' => {
    const luminance = relativeLuminance(hex);

    return 1.05 / (luminance + 0.05) >= (luminance + 0.05) / 0.05 ? 'light' : 'dark';
};
