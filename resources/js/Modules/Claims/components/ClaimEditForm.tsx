/**
 * Edit is one page with the wizard's blocks. The server lets an update change
 * who and where only by picking existing records, and refuses a save over a
 * change the editor has not seen (`updated_at`).
 */
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { CheckboxField, FormAlert, StickyFormBar, UnsavedChangesDialog } from '@/Components/Forms';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import { claimUrl, CTA, OUTLINE_ACCENT, withSaved, type ClaimDetail } from '../definitions';
import { useClaimCatalog } from '../hooks/useClaimCatalog';
import { claimSchema, claimValues, toUpdatePayload } from '../schemas/claim';
import CatalogAlert from './CatalogAlert';
import ClaimErrorSummary from './ClaimErrorSummary';
import CompanyFields from './CompanyFields';
import CustomerFields from './CustomerFields';
import DamageFields from './DamageFields';
import DetailFields from './DetailFields';
import type { ClaimFormApi } from './formApi';
import PropertyFields from './PropertyFields';

export default function ClaimEditForm({
    claim,
    canAssign,
}: {
    claim: ClaimDetail;
    canAssign: boolean;
}) {
    // Read once: a refused save refreshes the props, and must not adopt the newer version.
    const [openedClaim] = useState(claim);
    const [opened] = useState(() => claimValues(claim));
    const [openedVersion] = useState(claim.summary.updated_at);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const {
        form,
        errors,
        fieldError,
        nestedErrors,
        submit,
        submitAttempts,
        setField,
        clearErrors,
    } = useZodForm({ initial: opened, schema: claimSchema('review', 'edit') });
    const alertsRef = useRef<HTMLDivElement>(null);

    const statuses = useClaimCatalog('claim-statuses');
    const damageTypes = useClaimCatalog('type-damages');
    const causes = useClaimCatalog('causes-of-loss');
    const alliances = useClaimCatalog('alliance-companies');

    // A saved choice keeps its name while its list loads, and after it is deleted.
    const { summary } = openedClaim;
    const statusOptions = withSaved(statuses.options, [summary.claim_status]);
    const damageOptions = withSaved(damageTypes.options, [summary.type_damage]);
    const causeOptions = withSaved(causes.options, openedClaim.causes_of_loss);
    const allianceOptions = withSaved(
        alliances.options,
        openedClaim.alliances.map((row) => row.alliance_company),
    );

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);
    useFocusOnRejection(form.processing, alertsRef);

    const api: ClaimFormApi = {
        data: form.data,
        errorFor: fieldError,
        setField,
        clearErrors,
        disabled: form.processing,
    };

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        setSubmitError(null);
        submit(() => {
            const handlers = writeFailureHandlers(
                setSubmitError,
                'The claim could not be saved. Try again.',
            );
            form.transform((values) => toUpdatePayload(values, opened, openedVersion));
            form.put(claimUrl(claim.summary.uuid), {
                preserveScroll: true,
                preserveState: 'errors',
                onHttpException: handlers.onHttpException,
                onNetworkError: handlers.onNetworkError,
            });
        });
    };

    return (
        <>
            <form
                onSubmit={onSubmit}
                className="flex w-full flex-col gap-4"
                noValidate
                inert={form.processing}
            >
                <div ref={alertsRef} className="flex flex-col gap-3 empty:hidden">
                    <FormAlert message={submitError} />
                    <ClaimErrorSummary
                        errors={errors}
                        nested={nestedErrors}
                        values={form.data}
                        submitAttempts={submitAttempts}
                    />
                    <CatalogAlert catalogs={[statuses, damageTypes, causes, alliances]} />
                </div>

                <CustomerFields form={api} editing />
                <PropertyFields form={api} editing />
                <CompanyFields
                    form={api}
                    errors={errors}
                    alliances={allianceOptions}
                    loading={alliances.loading}
                />
                <DetailFields
                    form={api}
                    statuses={statusOptions}
                    damageTypes={damageOptions}
                    statusesLoading={statuses.loading}
                    damageTypesLoading={damageTypes.loading}
                    canAssign={canAssign}
                    editing
                />
                <DamageFields form={api} causes={causeOptions} loading={causes.loading} />
                <CheckboxField
                    name="customer_reviewed"
                    label="The customer has reviewed this information"
                    checked={form.data.customer_reviewed}
                    onChange={(checked) => setField('customer_reviewed', checked)}
                    disabled={form.processing}
                />

                <StickyFormBar
                    summary={claim.summary.claim_internal_id}
                    isDirty={form.isDirty}
                    processing={form.processing}
                    submitLabel="Save changes"
                    cancelLabel="Cancel"
                    onCancel={() => router.visit(claimUrl(claim.summary.uuid))}
                    idleLabel="Claim loaded"
                    idleTone="neutral"
                    submitClassName={CTA}
                    cancelClassName={OUTLINE_ACCENT}
                />
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}
