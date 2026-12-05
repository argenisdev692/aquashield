import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogShow, { type CatalogShowProps } from '@/Modules/Catalogs/components/CatalogShow';
import { catalogName, EMAIL_DATA as CATALOG } from '@/Modules/Catalogs/definitions';

type Props = CatalogShowProps & { emailRecord: Modules.EmailData.Data.EmailDataDetailData };

export default function EmailDataShow({ emailRecord, ...props }: Props) {
    const title = catalogName(CATALOG, emailRecord.data);

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogShow catalog={CATALOG} record={emailRecord.data} {...props} />
        </AppLayout>
    );
}
