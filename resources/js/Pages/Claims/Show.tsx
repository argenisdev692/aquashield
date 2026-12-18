import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import AppLayout from '@/Layouts/AppLayout';
import ClaimShow, { type ClaimShowProps } from '@/Modules/Claims/components/ClaimShow';
import { claimUrl, OUTLINE_ACCENT } from '@/Modules/Claims/definitions';

export default function Show(props: ClaimShowProps) {
    const title = `Claim ${props.claim.summary.claim_internal_id}`;

    return (
        <AppLayout
            title="Claim Details"
            subtitle="View all information and progress for this claim."
            breadcrumb={[{ label: 'Claims', href: claimUrl() }, { label: 'Claim Details' }]}
            actions={
                <Button
                    variant="outline"
                    size="lg"
                    className={OUTLINE_ACCENT}
                    render={<Link href={claimUrl()} />}
                    nativeButton={false}
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back to claims
                </Button>
            }
        >
            <Head title={title} />
            <ClaimShow {...props} />
        </AppLayout>
    );
}
