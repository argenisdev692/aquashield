import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PropertyShow, { type PropertyShowProps } from '@/Modules/Customers/components/PropertyShow';

type Props = Omit<PropertyShowProps, 'property' | 'customers'> & {
    property: Modules.Customers.Data.PropertyDetailData;
};

export default function PropertiesShow({ property, ...props }: Props) {
    return (
        <AppLayout title={property.data.address}>
            <Head title={property.data.address} />
            {/* Keyed: another property must never inherit this one's open dialog. */}
            <PropertyShow
                key={property.data.uuid}
                property={property.data}
                customers={property.customers}
                {...props}
            />
        </AppLayout>
    );
}
