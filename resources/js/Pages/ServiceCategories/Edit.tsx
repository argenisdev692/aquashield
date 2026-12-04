import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, SERVICE_CATEGORIES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function ServiceCategoriesEdit({
    serviceCategory,
}: {
    serviceCategory: Modules.ServiceCategories.Data.ServiceCategoryDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, serviceCategory.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={serviceCategory.data} />
        </AppLayout>
    );
}
