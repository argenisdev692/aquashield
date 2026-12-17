import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    FormAlert,
    FormErrorSummary,
    SelectField,
    StickyFormBar,
    TextareaField,
    TextField,
    UnsavedChangesDialog,
} from '@/Components/Forms';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import { productForm, productSchema } from '../schemas/product';

const LABELS: Record<string, string> = {
    category_uuid: 'Category',
    product_name: 'Product name',
    price: 'Price',
    unit: 'Unit',
    order_position: 'Order position',
    product_description: 'Description',
};

interface ProductFormProps {
    categories: Shared.Application.DTOs.SelectOptionData[];
    product?: Modules.Products.Data.ProductData;
}

export default function ProductForm({ categories, product }: ProductFormProps) {
    const editing = product !== undefined;
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: productForm(categories, product),
        schema: productSchema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            // A 422 fills the fields. Anything else keeps the draft and says why.
            const { onHttpException, onNetworkError } = writeFailureHandlers(
                setSubmitError,
                'The product could not be saved. Try again.',
            );
            const options = {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            } as const;

            if (product === undefined) {
                form.post('/products', options);

                return;
            }

            form.put(`/products/${product.uuid}`, options);
        });
    };

    const shared = (key: keyof typeof form.data) => ({
        name: key,
        label: LABELS[key],
        value: form.data[key],
        error: errors[key],
        disabled: form.processing,
        onBlur: () => touch(key),
    });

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
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <TextField
                            {...shared('product_name')}
                            onChange={(value) => setField('product_name', value)}
                            required
                            maxLength={255}
                            autoFocus={!editing}
                        />
                        <SelectField
                            {...shared('category_uuid')}
                            value={form.data.category_uuid || null}
                            onChange={(value) => setField('category_uuid', value ?? '')}
                            options={categories}
                            placeholder="Choose a category"
                            required
                        />
                        <TextField
                            {...shared('price')}
                            onChange={(value) => setField('price', value)}
                            inputMode="decimal"
                            hint="US dollars, for example 190.00."
                        />
                        <TextField
                            {...shared('unit')}
                            onChange={(value) => setField('unit', value)}
                            maxLength={50}
                            hint="For example EA, SF or HR."
                        />
                        <TextField
                            {...shared('order_position')}
                            onChange={(value) => setField('order_position', value)}
                            maxLength={255}
                        />
                        <div className="lg:col-span-2">
                            <TextareaField
                                {...shared('product_description')}
                                onChange={(value) => setField('product_description', value)}
                                rows={4}
                                maxLength={5000}
                            />
                        </div>
                    </CardContent>
                </Card>

                <StickyFormBar
                    summary={form.data.product_name || 'New product'}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel={editing ? 'Save changes' : 'Create product'}
                    cancelLabel="Cancel"
                    onCancel={() =>
                        router.visit(editing ? `/products/${product.uuid}` : '/products')
                    }
                    idleLabel={editing ? 'Product loaded' : 'New product'}
                    idleTone="neutral"
                    processingLabel={editing ? 'Saving…' : 'Creating…'}
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}
