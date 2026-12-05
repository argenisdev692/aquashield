import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ProductForm from '@/Modules/Products/components/ProductForm';

export default function ProductsEdit({
    product,
    categories,
}: {
    product: Modules.Products.Data.ProductDetailData;
    categories: Shared.Application.DTOs.SelectOptionData[];
}) {
    const title = `Edit ${product.data.product_name}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            {/* Keyed: another product must never inherit this one's draft. */}
            <ProductForm key={product.data.uuid} categories={categories} product={product.data} />
        </AppLayout>
    );
}
