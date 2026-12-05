import { z } from 'zod';

type ProductData = Modules.Products.Data.ProductData;
type CategoryOption = Shared.Application.DTOs.SelectOptionData;

/**
 * Mirrors `Modules\Products\Support\ProductValidation`; the server stays
 * authoritative. The price stays a string end to end: a float would round it.
 */
const PRICE_PATTERN = /^(\d{1,8}(\.\d{1,2})?|\.\d{1,2})$/;

const bounded = (max: number) => z.string().trim().max(max, `${max} characters maximum`);

export const productSchema = z.object({
    category_uuid: z.string().min(1, 'Choose a category'),
    product_name: bounded(255).min(1, 'Enter the product name'),
    price: z
        .string()
        .trim()
        .refine(
            (value) => value === '' || PRICE_PATTERN.test(value),
            'Enter an amount from 0 to 99999999.99, with up to two decimals and no commas',
        ),
    unit: bounded(50),
    order_position: bounded(255),
    product_description: bounded(5000),
});

export type ProductForm = z.infer<typeof productSchema>;

/**
 * Form values for a new product, or for the one being edited. A category that is
 * no longer offered starts empty, so the user has to pick a valid one.
 */
export function productForm(
    categories: readonly CategoryOption[],
    product?: ProductData,
): ProductForm {
    const offered = categories.some((category) => category.value === product?.category_uuid);

    return {
        category_uuid: offered ? (product?.category_uuid ?? '') : '',
        product_name: product?.product_name ?? '',
        price: product?.price ?? '',
        unit: product?.unit ?? '',
        order_position: product?.order_position ?? '',
        product_description: product?.product_description ?? '',
    };
}
