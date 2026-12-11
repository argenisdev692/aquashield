import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EsxFileIndex, { type EsxFileIndexProps } from '@/Modules/EsxFiles/components/EsxFileIndex';
import { ESX_FILES } from '@/Modules/EsxFiles/definitions';

export default function EsxFilesIndex(props: EsxFileIndexProps) {
    return (
        <AppLayout title={ESX_FILES.title}>
            <Head title={ESX_FILES.title} />
            <EsxFileIndex {...props} />
        </AppLayout>
    );
}
