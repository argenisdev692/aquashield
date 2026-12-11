import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateForm from '@/Modules/DocumentTemplates/components/TemplateForm';
import { DOCUMENT_TEMPLATES as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

const NO_OWNERS: Shared.Application.DTOs.SelectOptionData[] = [];

export default function DocumentTemplatesCreate() {
    const title = `New ${DEFINITION.singular}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <TemplateForm definition={DEFINITION} owners={NO_OWNERS} />
        </AppLayout>
    );
}
