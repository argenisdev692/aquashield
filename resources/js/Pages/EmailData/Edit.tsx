import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CatalogForm from '@/Modules/Catalogs/components/CatalogForm';
import { catalogName, EMAIL_DATA as CATALOG } from '@/Modules/Catalogs/definitions';

export default function EmailDataEdit({
    emailRecord,
}: {
    emailRecord: Modules.EmailData.Data.EmailDataDetailData;
}) {
    const title = `Edit ${catalogName(CATALOG, emailRecord.data)}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <CatalogForm catalog={CATALOG} record={emailRecord.data} />
        </AppLayout>
    );
}
