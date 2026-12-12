import { Head } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CustomerShow, { type CustomerShowProps } from '@/Modules/Customers/components/CustomerShow';

type Props = Omit<CustomerShowProps, 'customer' | 'properties'> & {
    customer: Modules.Customers.Data.CustomerDetailData;
};

export default function CustomersShow({ customer, ...props }: Props) {
    return (
        <AppLayout title={customer.data.full_name}>
            <Head title={customer.data.full_name} />
            <CustomerShow
                key={customer.data.uuid}
                customer={customer.data}
                properties={customer.properties}
                {...props}
            />
        </AppLayout>
    );
}
