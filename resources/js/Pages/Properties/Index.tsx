import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PropertyIndex, {
    type PropertyIndexProps,
} from '@/Modules/Customers/components/PropertyIndex';
import { PROPERTIES } from '@/Modules/Customers/definitions';

export default function PropertiesIndex(props: PropertyIndexProps) {
    return (
        <AppLayout title={PROPERTIES.title}>
            <Head title={PROPERTIES.title} />
            <PropertyIndex {...props} />
        </AppLayout>
    );
}
