/**
 * The six-step intake. One form holds every step, so nothing is lost moving
 * between them; each Continue checks its own step, and the last one sends the
 * whole claim. A field the server refuses brings the person back to its step.
 */
import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Lock } from 'lucide-react';
import { Activity, useEffect, useRef, useState } from 'react';
import { FormAlert, UnsavedChangesDialog } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { useFocusOnRejection, useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { writeFailureHandlers } from '@/lib/inertia-errors';
import { useNavigationGuard } from '@/lib/leave-guard';
import { claimUrl, CTA, OUTLINE_ACCENT, stepOfField, STEPS, type StepId } from '../definitions';
import { useClaimCatalog } from '../hooks/useClaimCatalog';
import { claimSchema, emptyClaim, toCreatePayload } from '../schemas/claim';
import CatalogAlert from './CatalogAlert';
import ClaimErrorSummary from './ClaimErrorSummary';
import ClaimOverview from './ClaimOverview';
import ClaimStepper from './ClaimStepper';
import CompanyFields from './CompanyFields';
import CustomerFields from './CustomerFields';
import DamageFields from './DamageFields';
import DetailFields from './DetailFields';
import type { ClaimFormApi } from './formApi';
import PropertyFields from './PropertyFields';
import ReviewStep from './ReviewStep';

const REVIEW = STEPS.length - 1;

export default function ClaimWizard({
    canAssign,
    googleMapsApiKey = '',
}: {
    canAssign: boolean;
    googleMapsApiKey?: string;
}) {
    const [current, setCurrent] = useState(0);
    const [reached, setReached] = useState(0);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const step = STEPS[current].id;
    const {
        form,
        errors,
        fieldError,
        nestedErrors,
        clientErrors,
        submit,
        submitAttempts,
        setField,
        clearErrors,
    } = useZodForm({ initial: emptyClaim(), schema: claimSchema(step) });
    const headingRef = useRef<HTMLDivElement>(null);
    const shown = useRef(current);
    const alertsRef = useRef<HTMLDivElement>(null);

    const statuses = useClaimCatalog('claim-statuses');
    const damageTypes = useClaimCatalog('type-damages');
    const causes = useClaimCatalog('causes-of-loss');
    const alliances = useClaimCatalog('alliance-companies');
    const catalogs = [statuses, damageTypes, causes, alliances];

    useUnsavedChangesWarning(form.isDirty);
    const navigationGuard = useNavigationGuard(form.isDirty);

    // A new step starts at its top, for the eyes and for a screen reader.
    useEffect(() => {
        if (shown.current !== current) {
            shown.current = current;
            headingRef.current?.focus();
        }
    }, [current]);

    // After the step effect, so a refused save ends on its message, not the step's top.
    useFocusOnRejection(form.processing, alertsRef);

    const api: ClaimFormApi = {
        data: form.data,
        errorFor: fieldError,
        setField,
        clearErrors,
        disabled: form.processing,
    };

    const open = (index: number): void => {
        // What blocked Continue belongs to the step being left.
        clearErrors(Object.keys(clientErrors));
        setSubmitError(null);
        setCurrent(index);
        setReached((furthest) => Math.max(furthest, index));
    };

    const stepErrors = Object.fromEntries(
        Object.entries(errors).filter(
            ([field]) => step === 'review' || stepOfField(field) === step,
        ),
    );
    const failed = new Set<StepId>(Object.keys(form.errors).map(stepOfField));

    /** The first step holding one of these fields, or -1. */
    const firstStepOf = (fields: readonly string[]): number =>
        STEPS.findIndex(({ id }) => fields.some((field) => stepOfField(field) === id));

    // Review checks every step, and a refused field on a hidden one cannot be reached.
    const openBlockedStep = (): void => {
        const result = claimSchema('review').safeParse(form.data);

        if (result.success) {
            return;
        }

        const first = firstStepOf(result.error.issues.map((issue) => String(issue.path[0])));

        if (first !== -1) {
            // Marked as shown, so the error summary keeps the focus, not the step's top.
            shown.current = first;
            setCurrent(first);
        }
    };

    const send = (): void => {
        setSubmitError(null);
        const handlers = writeFailureHandlers(
            setSubmitError,
            'The claim could not be saved. Try again.',
        );
        form.transform((values) => toCreatePayload(values));
        form.post(claimUrl(), {
            preserveScroll: true,
            preserveState: 'errors',
            onHttpException: handlers.onHttpException,
            onNetworkError: handlers.onNetworkError,
            onError: (refused) => {
                const first = firstStepOf(Object.keys(refused));

                if (first !== -1) {
                    setCurrent(first);
                }
            },
        });
    };

    const onSubmit = (event: React.SubmitEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        if (current === REVIEW) {
            openBlockedStep();
        }

        submit(() => {
            if (current === REVIEW) {
                send();
            } else {
                open(current + 1);
            }
        });
    };

    const content: Record<StepId, React.ReactNode> = {
        customer: <CustomerFields form={api} />,
        property: <PropertyFields form={api} googleMapsApiKey={googleMapsApiKey} />,
        companies: (
            <CompanyFields
                form={api}
                errors={errors}
                alliances={alliances.options}
                loading={alliances.loading}
            />
        ),
        details: (
            <DetailFields
                form={api}
                statuses={statuses.options}
                damageTypes={damageTypes.options}
                canAssign={canAssign}
                statusesLoading={statuses.loading}
                damageTypesLoading={damageTypes.loading}
            />
        ),
        damage: <DamageFields form={api} causes={causes.options} loading={causes.loading} />,
        review: (
            <ReviewStep
                form={api}
                catalogs={{
                    statuses: statuses.options,
                    damageTypes: damageTypes.options,
                    causes: causes.options,
                    alliances: alliances.options,
                }}
                onEdit={(id) => open(STEPS.findIndex((candidate) => candidate.id === id))}
            />
        ),
    };

    const next = STEPS[current + 1];
    const nameOf = (options: { value: string; label: string }[], value: string): string =>
        options.find((option) => option.value === value)?.label ?? '';

    return (
        <>
            <form onSubmit={onSubmit} noValidate inert={form.processing}>
                <div className="relative flex flex-col gap-6">
                    <div ref={headingRef} tabIndex={-1} className="focus:outline-none">
                        <p
                            role="status"
                            // From `sm` up it rides beside the page title, on the wave.
                            className="mb-3 ms-auto w-fit rounded-full bg-surface-0/90 px-5 py-2 text-sm font-semibold text-surface-900 ring-1 ring-aq-accent/50 sm:absolute sm:end-0 sm:-top-18 sm:mb-0 dark:bg-surface-900/90 dark:text-surface-0"
                        >
                            Step {current + 1} of {STEPS.length}
                            <span className="sr-only">: {STEPS[current].label}</span>
                        </p>
                        <ClaimStepper
                            current={current}
                            reached={reached}
                            failed={failed}
                            onSelect={open}
                        />
                    </div>

                    <div ref={alertsRef} className="flex flex-col gap-3 empty:hidden">
                        <FormAlert message={submitError} />
                        <ClaimErrorSummary
                            errors={stepErrors}
                            nested={nestedErrors}
                            values={form.data}
                            submitAttempts={submitAttempts}
                        />
                        <CatalogAlert catalogs={catalogs} />
                    </div>

                    <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
                        <div className="min-w-0">
                            {STEPS.map(({ id }) => (
                                // Hidden, not unmounted: pickers keep the names they loaded.
                                <Activity key={id} mode={id === step ? 'visible' : 'hidden'}>
                                    {content[id]}
                                </Activity>
                            ))}
                        </div>
                        <ClaimOverview
                            number={form.data.claim_internal_id}
                            status={nameOf(statuses.options, form.data.claim_status_uuid)}
                            damageType={nameOf(damageTypes.options, form.data.type_damage_uuid)}
                            customer={form.data.claimant?.label ?? ''}
                            property={
                                form.data.property_mode === 'existing'
                                    ? form.data.property_label
                                    : form.data.new_property.address
                            }
                        />
                    </div>

                    <div className="flex flex-wrap items-center gap-3 border-t border-aq-content-line pt-4">
                        <p className="flex items-center gap-2 text-sm text-surface-600 dark:text-surface-300">
                            <Lock className="size-4" aria-hidden="true" />
                            Your data is secure and encrypted
                        </p>
                        <div className="ms-auto flex flex-wrap items-center gap-3">
                            <Link
                                href={claimUrl()}
                                className="rounded-sm text-sm font-semibold text-aq-accent-text underline underline-offset-4 transition-opacity duration-150 hover:opacity-80 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none"
                            >
                                Cancel
                            </Link>
                            {current > 0 ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="lg"
                                    className={OUTLINE_ACCENT}
                                    onClick={() => open(current - 1)}
                                >
                                    <ArrowLeft className="size-4" aria-hidden="true" />
                                    Back
                                </Button>
                            ) : null}
                            {current < REVIEW && reached === REVIEW ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="lg"
                                    className={OUTLINE_ACCENT}
                                    onClick={() => submit(() => open(REVIEW))}
                                >
                                    Back to review
                                </Button>
                            ) : null}
                            <Button
                                type="submit"
                                size="lg"
                                className={CTA}
                                disabled={form.processing}
                            >
                                {next === undefined
                                    ? form.processing
                                        ? 'Creating…'
                                        : 'Create claim'
                                    : `Continue to ${next.label.toLowerCase()}`}
                                <ArrowRight className="size-4" aria-hidden="true" />
                            </Button>
                        </div>
                    </div>
                </div>
            </form>

            <UnsavedChangesDialog guard={navigationGuard} />
        </>
    );
}
