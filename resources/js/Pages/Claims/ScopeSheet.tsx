import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import AppLayout from '@/Layouts/AppLayout';
import ScopeSheet, { type ScopeSheetProps } from '@/Modules/Claims/components/ScopeSheet';
import { claimUrl, OUTLINE_ACCENT } from '@/Modules/Claims/definitions';

export default function ScopeSheetPage(props: ScopeSheetProps) {
    const claim = claimUrl(props.page.claim_uuid);
    const title = `Scope sheet ${props.page.claim_reference}`;

    return (
        <AppLayout
            title="Scope Sheet"
            subtitle="Record the property, the affected areas and register the inspection."
            breadcrumb={[
                { label: 'Claims', href: claimUrl() },
                { label: 'Claim Details', href: claim },
                { label: 'Scope Sheet' },
            ]}
            actions={
                <Button
                    variant="outline"
                    size="lg"
                    className={OUTLINE_ACCENT}
                    render={<Link href={claim} />}
                    nativeButton={false}
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back to claim
                </Button>
            }
        >
            <Head title={title} />
            <ScopeSheet {...props} />
        </AppLayout>
    );
}
