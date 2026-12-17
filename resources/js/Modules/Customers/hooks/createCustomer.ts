/**
 * Adds a customer from the property picker, without leaving the property. A
 * JSON request to the same route as the customer form: the server answers with
 * the new person as a picker option, or a 422 with the field errors.
 */
import { requestJson } from '@/lib/http';
import type { Option } from '../definitions';
import type { quickCustomerSchema } from '../schemas/customer';
import { isOption } from './searchCustomers';

export async function createCustomer(
    values: ReturnType<typeof quickCustomerSchema.parse>,
): Promise<Option> {
    const payload = await requestJson('/customers', { method: 'POST', body: values });

    if (!isOption(payload)) {
        throw new Error('Unexpected customer.');
    }

    return payload;
}
