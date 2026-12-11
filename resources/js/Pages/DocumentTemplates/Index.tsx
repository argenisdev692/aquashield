import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateIndex, {
    type TemplateIndexProps,
} from '@/Modules/DocumentTemplates/components/TemplateIndex';
import { DOCUMENT_TEMPLATES as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

const NO_OWNERS: Shared.Application.DTOs.SelectOptionData[] = [];

export default function DocumentTemplatesIndex(props: TemplateIndexProps) {
    return (
        <AppLayout title={DEFINITION.title}>
            <Head title={DEFINITION.title} />
            <TemplateIndex definition={DEFINITION} owners={NO_OWNERS} {...props} />
        </AppLayout>
    );
}
