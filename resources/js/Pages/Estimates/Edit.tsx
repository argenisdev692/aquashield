import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EstimateForm from '@/Modules/Estimates/components/EstimateForm';
import { estimateUrl, type EstimateDetail } from '@/Modules/Estimates/definitions';

export default function EstimatesEdit({ estimate }: { estimate: EstimateDetail }) {
    const { summary } = estimate;
    const title = `Edit estimate ${summary.number}`;

    return (
        <AppLayout
            title={title}
            breadcrumb={[
                { label: 'Estimates', href: estimateUrl() },
                { label: summary.number, href: estimateUrl(summary.uuid) },
                { label: 'Edit' },
            ]}
        >
            <Head title={title} />
            {/* Keyed: a newer version of the draft replaces what the form holds. */}
            <EstimateForm key={`${summary.uuid}:${summary.updated_at}`} estimate={estimate} />
        </AppLayout>
    );
}
