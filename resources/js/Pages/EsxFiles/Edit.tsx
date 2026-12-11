import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EsxFileForm from '@/Modules/EsxFiles/components/EsxFileForm';

export default function EsxFilesEdit({ file }: { file: Modules.EsxFiles.Data.EsxFileDetailData }) {
    const title = `Edit ${file.data.file_name}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            {/* Keyed: another file must never inherit this one's draft. */}
            <EsxFileForm key={file.data.uuid} file={file.data} />
        </AppLayout>
    );
}
