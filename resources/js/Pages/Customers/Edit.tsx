import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CustomerForm from '@/Modules/Customers/components/CustomerForm';

interface CustomersEditProps {
    customer: Modules.Customers.Data.CustomerData;
}

export default function CustomersEdit({ customer }: CustomersEditProps) {
    const title = `Edit ${customer.full_name}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            {/* Keyed: another customer must never inherit this one's draft. */}
            <CustomerForm key={customer.uuid} customer={customer} />
        </AppLayout>
    );
}
