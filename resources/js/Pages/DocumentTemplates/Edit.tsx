import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateForm from '@/Modules/DocumentTemplates/components/TemplateForm';
import { DOCUMENT_TEMPLATES as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

const NO_OWNERS: Shared.Application.DTOs.SelectOptionData[] = [];

export default function DocumentTemplatesEdit({
    template,
}: {
    template: Modules.DocumentTemplates.Data.DocumentTemplateDetailData;
}) {
    const title = `Edit ${template.data.template_name}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            {/* Keyed: another template must never inherit this one's draft. */}
            <TemplateForm
                key={template.data.uuid}
                definition={DEFINITION}
                template={template.data}
                owners={NO_OWNERS}
            />
        </AppLayout>
    );
}
