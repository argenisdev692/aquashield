import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PropertyForm from '@/Modules/Customers/components/PropertyForm';
import type { Option } from '@/Modules/Customers/definitions';

const TITLE = 'New property';

interface PropertiesCreateProps {
    roles: Option[];
    /** The customer the form was started from, by name only. */
    initialCustomer: Option | null;
    googleMapsApiKey: string;
}

export default function PropertiesCreate({
    roles,
    initialCustomer,
    googleMapsApiKey,
}: PropertiesCreateProps) {
    return (
        <AppLayout title={TITLE}>
            <Head title={TITLE} />
            {/* Keyed: a different starting customer must never inherit another draft. */}
            <PropertyForm
                key={initialCustomer?.value ?? 'new'}
                roles={roles}
                initialCustomer={initialCustomer}
                googleMapsApiKey={googleMapsApiKey}
            />
        </AppLayout>
    );
}
