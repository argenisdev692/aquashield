import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import TemplateIndex, {
    type TemplateIndexProps,
} from '@/Modules/DocumentTemplates/components/TemplateIndex';
import { DOCUMENT_TEMPLATE_ADJUSTERS as DEFINITION } from '@/Modules/DocumentTemplates/definitions';

export default function DocumentTemplateAdjustersIndex({
    publicAdjusters = [],
    ...props
}: TemplateIndexProps & { publicAdjusters?: Shared.Application.DTOs.SelectOptionData[] }) {
    return (
        <AppLayout title={DEFINITION.title}>
            <Head title={DEFINITION.title} />
            <TemplateIndex definition={DEFINITION} owners={publicAdjusters} {...props} />
        </AppLayout>
    );
}
