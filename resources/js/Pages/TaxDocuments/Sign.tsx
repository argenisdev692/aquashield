/**
 * Signing for AquaShield, on screen. This is the company certifying under
 * penalties of perjury, so the page shows what is being signed, the exact
 * wording the server will record (and its hash, which goes back with the
 * signature), and who the signer is: the signed-in account, never a typed name.
 *
 * What the server refuses stays the server's: the right to sign, the payee being
 * the company, a draft that is complete. The screen says so earlier, it does not
 * decide.
 */
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, PenLine } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    AppButton,
    CheckboxField,
    FormAlert,
    FormErrorSummary,
    SignatureField,
} from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import AppLayout from '@/Layouts/AppLayout';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import W9Summary from '@/Modules/TaxDocuments/components/W9Summary';
import {
    formUrl,
    payeeUrl,
    signingGaps,
    type Payee,
    type W9Form,
} from '@/Modules/TaxDocuments/definitions';
import { newSigning, signingSchema } from '@/Modules/TaxDocuments/schemas/signing';

type Certification = Modules.TaxDocuments.Data.W9CertificationData;

const LABELS: Record<string, string> = {
    signature_image: 'Signature',
    certification: 'Certification',
    certification_sha256: 'Certification wording',
    // Refusals the server words for the whole draft.
    status: 'Status',
    name: 'Name',
    tax_classification: 'Tax classification',
    llc_classification: 'LLC tax classification',
    other_classification: 'Other classification',
    address: 'Address',
    city: 'City',
    state: 'State',
    zip_code: 'ZIP code',
    tin_type: 'Type of number',
    tin: 'Taxpayer identification number',
};

interface SignProps {
    payee: Payee;
    form: W9Form;
    certification: Certification;
    /** The signed-in account's name: printed as the signer, never typed. */
    signerName: string;
}

function Incomplete({ draft }: { draft: W9Form }) {
    const gaps = signingGaps(draft);

    return (
        <Card>
            <CardHeader>
                <CardTitle>This draft is not ready to sign</CardTitle>
                <CardDescription>Fill in what is missing, then come back to sign.</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <ul className="list-disc pl-5 text-sm text-surface-800 dark:text-surface-100">
                    {gaps.map((gap) => (
                        <li key={gap.field}>{gap.label}</li>
                    ))}
                </ul>
                <div>
                    <Button
                        render={<Link href={formUrl(draft.uuid, '/edit')} />}
                        nativeButton={false}
                    >
                        Complete the draft
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}

function SigningForm({
    draft,
    payeeUuid,
    certification,
    signerName,
}: {
    draft: W9Form;
    payeeUuid: string;
    certification: Certification;
    signerName: string;
}) {
    const { form, errors, submit, submitAttempts, touch, setField } = useZodForm({
        initial: newSigning(certification.sha256),
        schema: signingSchema,
    });
    const [submitError, setSubmitError] = useState<string | null>(null);
    const alertsRef = useRef<HTMLDivElement>(null);

    useUnsavedChangesWarning(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    const lines = certification.wording.split('\n');

    const onSubmit = (event: React.FormEvent): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            const { onHttpException, onNetworkError } = writeFailureHandlers(
                setSubmitError,
                'The form could not be signed. Try again.',
            );

            form.post(formUrl(draft.uuid, '/sign'), {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException,
                onNetworkError,
            });
        });
    };

    return (
        <form
            onSubmit={onSubmit}
            noValidate
            inert={form.processing}
            className="flex flex-col gap-6"
            aria-label={`Sign version ${draft.version}`}
        >
            <div ref={alertsRef} className="flex flex-col gap-3 empty:hidden">
                <FormAlert message={submitError} />
                <FormErrorSummary errors={errors} labels={LABELS} submitAttempts={submitAttempts} />
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Certification</CardTitle>
                    <CardDescription>
                        Part II of Form W-9, word for word as it is recorded with your signature.
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-col gap-3 text-sm text-surface-900 dark:text-surface-0">
                    {lines.map((line) => (
                        <p
                            key={line}
                            className={
                                certification.item2_struck && line.startsWith('2.')
                                    ? 'line-through decoration-2'
                                    : undefined
                            }
                        >
                            {line}
                        </p>
                    ))}
                    {certification.item2_struck ? (
                        <p className="rounded-lg border border-aq-warning/40 bg-aq-warning/5 px-3 py-2 text-aq-warning-strong">
                            Item 2 is crossed out because this form says it is subject to backup
                            withholding. You are not certifying it.
                        </p>
                    ) : null}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Sign</CardTitle>
                    <CardDescription>
                        Signing as <strong>{signerName}</strong>, the account you are signed in
                        with. The name cannot be changed here.
                    </CardDescription>
                </CardHeader>
                <CardContent className="flex flex-col gap-5">
                    <CheckboxField
                        name="certification"
                        label="I have read the certification above and I accept it, under penalties of perjury, for AquaShield."
                        checked={form.data.certification}
                        error={errors.certification}
                        disabled={form.processing}
                        onBlur={() => touch('certification')}
                        onChange={(checked) => setField('certification', checked)}
                        required
                    />
                    <SignatureField
                        name="signature_image"
                        label="Signature"
                        value={form.data.signature_image}
                        error={errors.signature_image}
                        disabled={form.processing}
                        onBlur={() => touch('signature_image')}
                        onChange={(value) => setField('signature_image', value)}
                        hint="Draw with a finger, a pen or the mouse. Once signed, the form cannot be changed."
                        required
                    />
                </CardContent>
            </Card>

            <div className="flex flex-wrap items-center justify-end gap-3">
                <Button
                    render={<Link href={payeeUrl(payeeUuid)} />}
                    nativeButton={false}
                    variant="outline"
                    disabled={form.processing}
                >
                    Cancel
                </Button>
                <AppButton type="submit" loading={form.processing}>
                    <PenLine className="size-4" aria-hidden="true" />
                    {form.processing ? 'Signing…' : `Sign version ${draft.version}`}
                </AppButton>
            </div>
        </form>
    );
}

export default function TaxDocumentsSign({ payee, form, certification, signerName }: SignProps) {
    const title = `Sign version ${form.version} · ${payee.display_name}`;
    const ready = signingGaps(form).length === 0;

    return (
        <AppLayout
            title={title}
            subtitle="Review the form, read the certification, then sign."
            actions={
                <Button
                    render={<Link href={payeeUrl(payee.uuid)} />}
                    nativeButton={false}
                    variant="outline"
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    {payee.display_name}
                </Button>
            }
        >
            <Head title={title} />

            <div className="mx-auto flex max-w-4xl flex-col gap-6">
                <Card>
                    <CardHeader>
                        <CardTitle>What you are signing</CardTitle>
                        <CardDescription>
                            Version {form.version}. The taxpayer number is shown masked; the signed
                            form carries the whole number.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <W9Summary form={form} />
                    </CardContent>
                </Card>

                {ready ? (
                    <SigningForm
                        key={form.uuid}
                        draft={form}
                        payeeUuid={payee.uuid}
                        certification={certification}
                        signerName={signerName}
                    />
                ) : (
                    <Incomplete draft={form} />
                )}
            </div>
        </AppLayout>
    );
}
