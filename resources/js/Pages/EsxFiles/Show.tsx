import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EsxFileShow, { type EsxFileShowProps } from '@/Modules/EsxFiles/components/EsxFileShow';

type Props = EsxFileShowProps & {
    file: Modules.EsxFiles.Data.EsxFileDetailData;
};

export default function EsxFilesShow({ file, ...props }: Props) {
    return (
        <AppLayout title={file.data.file_name}>
            <Head title={file.data.file_name} />
            <EsxFileShow file={file.data} {...props} />
        </AppLayout>
    );
}
