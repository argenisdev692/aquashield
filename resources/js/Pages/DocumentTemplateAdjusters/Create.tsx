import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateForm from '@/Modules/DocumentTemplates/components/TemplateForm';
import { DOCUMENT_TEMPLATE_ADJUSTERS as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

export default function DocumentTemplateAdjustersCreate({
    publicAdjusters = [],
}: {
    publicAdjusters?: Shared.Application.DTOs.SelectOptionData[];
}) {
    const title = `New ${DEFINITION.singular}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <TemplateForm definition={DEFINITION} owners={publicAdjusters} />
        </AppLayout>
    );
}
