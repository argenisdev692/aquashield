import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ProjectTypeForm from '@/Modules/Portfolios/components/ProjectTypeForm';

export default function ProjectTypesEdit({
    projectType,
    serviceCategories,
}: {
    projectType: Modules.Portfolios.Data.ProjectTypeDetailData;
    serviceCategories: Shared.Application.DTOs.SelectOptionData[];
}) {
    const title = `Edit ${projectType.data.title}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            {/* Keyed: another project type must never inherit this one's draft. */}
            <ProjectTypeForm
                key={projectType.data.uuid}
                categories={serviceCategories}
                projectType={projectType.data}
            />
        </AppLayout>
    );
}
