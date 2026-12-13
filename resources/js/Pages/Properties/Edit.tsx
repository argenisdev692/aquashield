import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PropertyForm from '@/Modules/Customers/components/PropertyForm';
import type { Option } from '@/Modules/Customers/definitions';

interface PropertiesEditProps {
    property: Modules.Customers.Data.PropertyData;
    roles: Option[];
    googleMapsApiKey: string;
}

export default function PropertiesEdit({ property, roles, googleMapsApiKey }: PropertiesEditProps) {
    const title = `Edit ${property.address}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            {/* Keyed: another property must never inherit this one's draft. */}
            <PropertyForm
                key={property.uuid}
                property={property}
                roles={roles}
                googleMapsApiKey={googleMapsApiKey}
            />
        </AppLayout>
    );
}
