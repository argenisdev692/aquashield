import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CustomerForm from '@/Modules/Customers/components/CustomerForm';

const TITLE = 'New customer';

export default function CustomersCreate() {
    return (
        <AppLayout title={TITLE}>
            <Head title={TITLE} />
            <CustomerForm />
        </AppLayout>
    );
}
