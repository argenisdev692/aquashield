import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EsxFileForm from '@/Modules/EsxFiles/components/EsxFileForm';

const TITLE = 'Upload ESX file';

export default function EsxFilesCreate() {
    return (
        <AppLayout title={TITLE}>
            <Head title={TITLE} />
            <EsxFileForm />
        </AppLayout>
    );
}
