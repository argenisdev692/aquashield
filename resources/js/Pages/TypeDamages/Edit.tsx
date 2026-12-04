import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, TYPE_DAMAGES as CATALOG } from '@/Modules/Catalogs/definitions';

export default function TypeDamagesEdit({
    typeDamage,
}: {
    typeDamage: Modules.TypeDamages.Data.TypeDamageDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, typeDamage.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={typeDamage.data} />
        </AppLayout>
    );
}
