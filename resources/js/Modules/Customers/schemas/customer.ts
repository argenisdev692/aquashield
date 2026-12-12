import { z } from 'zod';
import { phoneField } from '@/lib/phone';
import type { Customer } from '../definitions';

/**
 * Mirrors `Modules\Customers\Support\CustomerValidation`. The server normalises
 * (squished names, lower-case e-mail, E.164 phones) and checks the one rule a
 * browser cannot: an e-mail belongs to one active customer.
 */
export const CUSTOMER_NAME_MAX = 120;
export const CUSTOMER_EMAIL_MAX = 255;

export const customerSchema = z.object({
    first_name: z
        .string()
        .trim()
        .min(1, 'Enter a first name')
        .max(CUSTOMER_NAME_MAX, `${CUSTOMER_NAME_MAX} characters maximum`),
    last_name: z.string().trim().max(CUSTOMER_NAME_MAX, `${CUSTOMER_NAME_MAX} characters maximum`),
    email: z
        .string()
        .trim()
        .min(1, 'Enter an email address')
        .max(CUSTOMER_EMAIL_MAX, `${CUSTOMER_EMAIL_MAX} characters maximum`)
        .email('Enter a valid email address'),
    cell_phone: phoneField({ country: 'US' }),
    home_phone: phoneField({ country: 'US' }),
    occupation: z.string().trim().max(CUSTOMER_NAME_MAX, `${CUSTOMER_NAME_MAX} characters maximum`),
});

export type CustomerFormValues = z.infer<typeof customerSchema>;

/** Form values for a new customer, or for the one being edited. */
export function customerForm(customer?: Customer): CustomerFormValues {
    return {
        first_name: customer?.first_name ?? '',
        last_name: customer?.last_name ?? '',
        email: customer?.email ?? '',
        cell_phone: customer?.cell_phone ?? '',
        home_phone: customer?.home_phone ?? '',
        occupation: customer?.occupation ?? '',
    };
}
