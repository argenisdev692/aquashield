import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ProductForm from '@/Modules/Products/components/ProductForm';

export default function ProductsCreate({
    categories,
}: {
    categories: Shared.Application.DTOs.SelectOptionData[];
}) {
    return (
        <AppLayout title="New product">
            <Head title="New product" />
            <ProductForm categories={categories} />
        </AppLayout>
    );
}
