import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CustomerIndex, {
    type CustomerIndexProps,
} from '@/Modules/Customers/components/CustomerIndex';
import { CUSTOMERS } from '@/Modules/Customers/definitions';

export default function CustomersIndex(props: CustomerIndexProps) {
    return (
        <AppLayout title={CUSTOMERS.title}>
            <Head title={CUSTOMERS.title} />
            <CustomerIndex {...props} />
        </AppLayout>
    );
}
