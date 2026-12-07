import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PortfolioForm from '@/Modules/Portfolios/components/PortfolioForm';

export default function PortfoliosCreate({
    projectTypes,
    statuses,
}: {
    projectTypes: Shared.Application.DTOs.SelectOptionData[];
    statuses: Shared.Application.DTOs.SelectOptionData[];
}) {
    return (
        <AppLayout title="New portfolio">
            <Head title="New portfolio" />
            <PortfolioForm projectTypes={projectTypes} statuses={statuses} />
        </AppLayout>
    );
}
