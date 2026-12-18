import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ClaimIndex, { type ClaimIndexProps } from '@/Modules/Claims/components/ClaimIndex';

export default function Index(props: ClaimIndexProps) {
    return (
        <AppLayout title="Claims" subtitle="File and follow your customers' insurance claims.">
            <Head title="Claims" />
            <ClaimIndex {...props} />
        </AppLayout>
    );
}
