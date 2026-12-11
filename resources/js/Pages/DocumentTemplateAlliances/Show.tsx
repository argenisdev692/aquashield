import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateShow, {
    type TemplateShowProps,
} from '@/Modules/DocumentTemplates/components/TemplateShow';
import { DOCUMENT_TEMPLATE_ALLIANCES as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

type Props = TemplateShowProps & {
    template: Modules.DocumentTemplates.Data.DocumentTemplateDetailData;
};

export default function DocumentTemplateAlliancesShow({ template, ...props }: Props) {
    return (
        <AppLayout title={template.data.template_name}>
            <Head title={template.data.template_name} />
            <TemplateShow definition={DEFINITION} template={template.data} {...props} />
        </AppLayout>
    );
}
