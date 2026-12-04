import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, SERVICE_CATEGORIES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & {
    serviceCategory: Modules.ServiceCategories.Data.ServiceCategoryDetailData;
};

export default function ServiceCategoriesShow({ serviceCategory, ...props }: Props) {
    const title = catalogName(CATALOG, serviceCategory.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={serviceCategory.data} {...props} />
        </AppLayout>
    );
}
