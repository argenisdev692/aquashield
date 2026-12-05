import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, CATEGORY_PRODUCTS as CATALOG } from '@/Modules/Catalogs/definitions';

export default function CategoryProductsEdit({
    categoryProduct,
}: {
    categoryProduct: Modules.Products.Data.CategoryProductDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, categoryProduct.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={categoryProduct.data} />
        </AppLayout>
    );
}
