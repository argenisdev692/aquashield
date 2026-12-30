/** Choose the claim and its approved estimate, then fill the draft. */
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { FilterSelectField, FormAlert, SelectField } from '@/Components/Forms';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import AppLayout from '@/Layouts/AppLayout';
import { money } from '@/Modules/Estimates/definitions';
import InvoiceForm from '@/Modules/Invoices/components/InvoiceForm';
import { invoiceUrl } from '@/Modules/Invoices/definitions';
import { searchInvoiceClaims } from '@/Modules/Invoices/hooks/invoiceRequests';

interface Props {
    claim: Shared.Application.DTOs.SelectOptionData | null;
    /** A claim was asked for, but it has no approved estimate or it is not theirs. */
    claimNotReady: boolean;
    source: Modules.Invoices.Data.InvoiceSourceData | null;
    today: string;
}

export default function InvoicesCreate({ claim, claimNotReady, source, today }: Props) {
    // The old draft is still on screen while another claim or estimate loads: it takes no input.
    const [switching, setSwitching] = useState(false);

    const choose = (claimUuid: string, estimate?: string): void => {
        const query = new URLSearchParams({
            claim: claimUuid,
            ...(estimate !== undefined && { estimate }),
        });

        router.visit(invoiceUrl(undefined, `/create?${query}`), {
            onStart: () => setSwitching(true),
            onFinish: () => setSwitching(false),
        });
    };

    return (
        <AppLayout
            title="New invoice"
            breadcrumb={[{ label: 'Invoices', href: invoiceUrl() }, { label: 'New invoice' }]}
        >
            <Head title="New invoice" />
            <div className="flex flex-col gap-4">
                <FormAlert
                    message={
                        claimNotReady
                            ? 'That claim cannot be invoiced yet: approve one of its estimates first, or choose another claim.'
                            : null
                    }
                />

                <Card>
                    <CardHeader>
                        <CardTitle>What is billed</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-5 lg:grid-cols-2">
                        <FilterSelectField
                            name="claim_uuid"
                            label="Claim"
                            value={claim?.value ?? null}
                            onChange={(value) => {
                                if (value !== null) {
                                    choose(String(value));
                                }
                            }}
                            options={claim === null ? [] : [claim]}
                            fetcher={searchInvoiceClaims}
                            placeholder="Choose a claim"
                            emptyText="No claim with an approved estimate."
                            hint="Only claims with an approved estimate are listed."
                            clearable={false}
                            disabled={switching}
                            required
                        />
                        {source === null ? null : (
                            <SelectField
                                name="estimate_uuid"
                                label="Approved estimate"
                                value={source.estimate_uuid}
                                onChange={(value) => {
                                    if (value !== null && value !== source.estimate_uuid) {
                                        choose(source.claim_uuid, value);
                                    }
                                }}
                                options={source.estimates.map((estimate) => ({
                                    value: estimate.uuid,
                                    label: `${estimate.number} · ${money(estimate.total)}`,
                                }))}
                                disabled={switching}
                                required
                            />
                        )}
                    </CardContent>
                </Card>

                <p role="status" className="text-sm empty:hidden">
                    {switching ? 'Loading the estimate…' : null}
                </p>

                {/* Keyed: another claim or estimate must never inherit this draft. */}
                {source === null ? null : (
                    <div inert={switching} aria-busy={switching || undefined}>
                        <InvoiceForm
                            key={`${source.claim_uuid}:${source.estimate_uuid}`}
                            source={source}
                            today={today}
                        />
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
