export interface SelectOption {
    label: string;
    value: string | number;
    disabled?: boolean;
}

/**
 * The subset of a Google Place that maps 1:1 onto the profile address fields.
 *
 * `address` is only the street line; `address_2` is deliberately absent because
 * Google does not supply it. A form empties it when it applies a selection.
 *
 * The canonical declaration lives in `lib/google-maps.ts` because the mapping
 * code owns it. This re-export keeps the form-kit public surface stable.
 */
export type { AddressSelection } from '@/lib/google-maps';
