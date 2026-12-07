import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PortfolioForm from '@/Modules/Portfolios/components/PortfolioForm';
import PortfolioGalleryManager from '@/Modules/Portfolios/components/PortfolioGalleryManager';

export default function PortfoliosEdit({
    portfolio,
    projectTypes,
    statuses,
}: {
    portfolio: Modules.Portfolios.Data.PortfolioDetailData;
    projectTypes: Shared.Application.DTOs.SelectOptionData[];
    statuses: Shared.Application.DTOs.SelectOptionData[];
}) {
    const title = `Edit ${portfolio.data.title}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            <div className="flex flex-col gap-6">
                {/* Keyed: another portfolio must never inherit this one's draft. */}
                <PortfolioForm
                    key={portfolio.data.uuid}
                    projectTypes={projectTypes}
                    statuses={statuses}
                    portfolio={portfolio.data}
                />
                <div className="mx-auto w-full max-w-5xl pb-6">
                    <PortfolioGalleryManager
                        key={portfolio.data.uuid}
                        portfolioUuid={portfolio.data.uuid}
                        images={portfolio.images}
                    />
                </div>
            </div>
        </AppLayout>
    );
}
