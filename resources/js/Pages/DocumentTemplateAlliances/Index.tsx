import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateIndex, {
    type TemplateIndexProps,
} from '@/Modules/DocumentTemplates/components/TemplateIndex';
import { DOCUMENT_TEMPLATE_ALLIANCES as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

export default function DocumentTemplateAlliancesIndex({
    allianceCompanies,
    ...props
}: TemplateIndexProps & { allianceCompanies: Shared.Application.DTOs.SelectOptionData[] }) {
    return (
        <AppLayout title={DEFINITION.title}>
            <Head title={DEFINITION.title} />
            <TemplateIndex definition={DEFINITION} owners={allianceCompanies} {...props} />
        </AppLayout>
    );
}
