import { z } from 'zod';
import { personNameSchema } from '@/lib/names';
import { phoneField } from '@/lib/phone';
import type { Customer } from '../definitions';

/**
 * Mirrors `Modules\Customers\Support\CustomerValidation`. A first name, a last
 * name and an e-mail are required, and a new customer also needs a cell phone.
 * The server normalises (squished names,
 * lower-case e-mail, E.164 phones) and checks the one rule a browser cannot: an
 * e-mail belongs to one active customer.
 */
export const CUSTOMER_OCCUPATION_MAX = 120;
export const CUSTOMER_EMAIL_MAX = 255;

export const customerSchema = z.object({
    first_name: personNameSchema('first name'),
    last_name: personNameSchema('last name'),
    email: z
        .string()
        .trim()
        .min(1, 'Enter an email address')
        .max(CUSTOMER_EMAIL_MAX, `${CUSTOMER_EMAIL_MAX} characters maximum`)
        .email('Enter a valid email address'),
    cell_phone: phoneField({ country: 'US' }),
    home_phone: phoneField({ country: 'US' }),
    occupation: z
        .string()
        .trim()
        .max(CUSTOMER_OCCUPATION_MAX, `${CUSTOMER_OCCUPATION_MAX} characters maximum`),
});

export const newCustomerSchema = customerSchema.extend({
    cell_phone: phoneField({ country: 'US' }).min(1, 'Enter a cell phone number'),
});

/** What the property picker asks for; the full file is edited on the customer's own page. */
export const quickCustomerSchema = newCustomerSchema.pick({
    first_name: true,
    last_name: true,
    email: true,
    cell_phone: true,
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
