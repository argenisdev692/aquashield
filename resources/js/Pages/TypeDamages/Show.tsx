import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, TYPE_DAMAGES as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & { typeDamage: Modules.TypeDamages.Data.TypeDamageDetailData };

export default function TypeDamagesShow({ typeDamage, ...props }: Props) {
    const title = catalogName(CATALOG, typeDamage.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={typeDamage.data} {...props} />
        </AppLayout>
    );
}
