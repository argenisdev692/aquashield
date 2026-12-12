import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CustomerForm from '@/Modules/Customers/components/CustomerForm';

interface CustomersEditProps {
    customer: Modules.Customers.Data.CustomerDetailData;
}

export default function CustomersEdit({ customer }: CustomersEditProps) {
    const title = `Edit ${customer.data.full_name}`;

    return (
        <AppLayout title={title}>
            <Head title={title} />
            {/* Keyed: another customer must never inherit this one's draft. */}
            <CustomerForm key={customer.data.uuid} customer={customer.data} />
        </AppLayout>
    );
}
