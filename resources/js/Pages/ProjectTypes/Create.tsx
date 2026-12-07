import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ProjectTypeForm from '@/Modules/Portfolios/components/ProjectTypeForm';

export default function ProjectTypesCreate({
    serviceCategories,
}: {
    serviceCategories: Shared.Application.DTOs.SelectOptionData[];
}) {
    return (
        <AppLayout title="New project type">
            <Head title="New project type" />
            <ProjectTypeForm categories={serviceCategories} />
        </AppLayout>
    );
}
