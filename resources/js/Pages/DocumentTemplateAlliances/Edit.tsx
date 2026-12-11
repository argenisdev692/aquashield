import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateForm from '@/Modules/DocumentTemplates/components/TemplateForm';
import { DOCUMENT_TEMPLATE_ALLIANCES as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

export default function DocumentTemplateAlliancesEdit({
    allianceCompanies,
    template,
}: {
    template: Modules.DocumentTemplates.Data.DocumentTemplateDetailData;
    allianceCompanies: Shared.Application.DTOs.SelectOptionData[];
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
                owners={allianceCompanies}
            />
        </AppLayout>
    );
}
