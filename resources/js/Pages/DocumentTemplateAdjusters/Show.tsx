import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateShow, {
    type TemplateShowProps,
} from '@/Modules/DocumentTemplates/components/TemplateShow';
import { DOCUMENT_TEMPLATE_ADJUSTERS as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

type Props = TemplateShowProps & {
    template: Modules.DocumentTemplates.Data.DocumentTemplateDetailData;
};

export default function DocumentTemplateAdjustersShow({ template, ...props }: Props) {
    return (
        <AppLayout title={template.data.template_name}>
            <Head title={template.data.template_name} />
            <TemplateShow definition={DEFINITION} template={template.data} {...props} />
        </AppLayout>
    );
}
