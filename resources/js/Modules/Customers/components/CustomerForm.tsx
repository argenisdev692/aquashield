/**
 * Create and edit share one form. A 422 fills the fields (an e-mail another
 * customer holds shows under the e-mail); any other failure keeps the draft and
 * says why. Names and occupation are capitalized as they are typed; the server
 * normalises them again, along with the e-mail and the phones.
 */
import { router, usePage } from '@inertiajs/react';
import { Mail, UserRound } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    FormAlert,
    FormErrorSummary,
    PersonNameField,
    PhoneField,
    StickyFormBar,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import { capitalizeWords } from '@/lib/names';
import { cancelTarget, customerUrl, CUSTOMERS, type Customer } from '../definitions';
import {
    CUSTOMER_EMAIL_MAX,
    CUSTOMER_OCCUPATION_MAX,
    customerForm,
    customerSchema,
    newCustomerSchema,
} from '../schemas/customer';

const LABELS: Record<string, string> = {
    first_name: 'First name',
    last_name: 'Last name',
    occupation: 'Occupation',
    email: 'Email',
    cell_phone: 'Cell phone',
    home_phone: 'Home phone',
    updated_at: 'Newer changes',
};

interface CustomerFormProps {
    customer?: Customer;
}

export default function CustomerForm({ customer }: CustomerFormProps) {
    const editing = customer !== undefined;
    const { authPermissions } = usePage().props;
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: customerForm(customer),
        schema: editing ? customerSchema : newCustomerSchema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    // Read once: a refused save refreshes the props, and must not adopt the newer version.
    const [openedVersion] = useState(customer?.updated_at ?? null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    const cancelHref = cancelTarget(authPermissions, [
        ...(editing ? [['VIEW_CUSTOMER', customerUrl(customer.uuid)] as const] : []),
        ['VIEW_ANY_CUSTOMER', customerUrl()],
    ]);
    const fullName = [form.data.first_name, form.data.last_name]
        .filter((part) => part.trim() !== '')
        .join(' ');

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            const handlers = writeFailureHandlers(
                setSubmitError,
                `The ${CUSTOMERS.singular} could not be saved. Try again.`,
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors' as const,
                onHttpException: handlers.onHttpException,
                onNetworkError: handlers.onNetworkError,
            };

            if (editing) {
                form.transform((values) => ({ ...values, updated_at: openedVersion }));
                form.put(customerUrl(customer.uuid), options);
            } else {
                form.post(customerUrl(), options);
            }
        });
    };

    return (
        <>
            <form
                onSubmit={onSubmit}
                className="flex w-full flex-col gap-6"
                noValidate
                inert={form.processing}
            >
                <div ref={alertsRef} className="flex flex-col gap-3 empty:hidden">
                    <FormAlert message={submitError} />
                    <FormErrorSummary
                        errors={errors}
                        labels={LABELS}
                        submitAttempts={submitAttempts}
                    />
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <UserRound className="size-4 text-aq-accent" aria-hidden="true" />
                            Who they are
                        </CardTitle>
                        <CardDescription>
                            Names as the customer writes them. First and last name are required.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <PersonNameField
                            name="first_name"
                            label={LABELS.first_name}
                            value={form.data.first_name}
                            error={errors.first_name}
                            disabled={form.processing}
                            onBlur={() => touch('first_name')}
                            onChange={(value) => setField('first_name', value)}
                            autocomplete="given-name"
                            autoFocus={!editing}
                            required
                        />
                        <PersonNameField
                            name="last_name"
                            label={LABELS.last_name}
                            value={form.data.last_name}
                            error={errors.last_name}
                            disabled={form.processing}
                            onBlur={() => touch('last_name')}
                            onChange={(value) => setField('last_name', value)}
                            autocomplete="family-name"
                            required
                        />
                        <div className="sm:col-span-2">
                            <TextField
                                name="occupation"
                                label={LABELS.occupation}
                                value={form.data.occupation}
                                error={errors.occupation}
                                disabled={form.processing}
                                onBlur={() => touch('occupation')}
                                onChange={(value) => setField('occupation', value)}
                                format={capitalizeWords}
                                autoCapitalize="words"
                                maxLength={CUSTOMER_OCCUPATION_MAX}
                                autocomplete="organization-title"
                                hint="Optional. Helps the office recognise the person at a glance."
                            />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Mail className="size-4 text-aq-accent" aria-hidden="true" />
                            How to reach them
                        </CardTitle>
                        <CardDescription>
                            One active customer per email. Phones are saved with the country code.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <TextField
                                name="email"
                                label={LABELS.email}
                                type="email"
                                value={form.data.email}
                                error={errors.email}
                                disabled={form.processing}
                                onBlur={() => touch('email')}
                                onChange={(value) => setField('email', value)}
                                maxLength={CUSTOMER_EMAIL_MAX}
                                autocomplete="email"
                                autoCapitalize="none"
                                required
                            />
                        </div>
                        <PhoneField
                            name="cell_phone"
                            label={LABELS.cell_phone}
                            value={form.data.cell_phone}
                            error={errors.cell_phone}
                            disabled={form.processing}
                            onBlur={() => touch('cell_phone')}
                            onChange={(value) => setField('cell_phone', value)}
                            country="US"
                            required={!editing}
                        />
                        <PhoneField
                            name="home_phone"
                            label={LABELS.home_phone}
                            value={form.data.home_phone}
                            error={errors.home_phone}
                            disabled={form.processing}
                            onBlur={() => touch('home_phone')}
                            onChange={(value) => setField('home_phone', value)}
                            country="US"
                        />
                    </CardContent>
                </Card>

                <StickyFormBar
                    summary={fullName || `New ${CUSTOMERS.singular}`}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save changes' : 'Create customer'}
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(cancelHref)}
                    idleLabel={editing ? 'Customer loaded' : `New ${CUSTOMERS.singular}`}
                    idleTone="neutral"
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}
