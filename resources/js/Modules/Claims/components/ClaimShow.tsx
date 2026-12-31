/**
 * One claim: the summary band, its tabs, the four information cards, the quick
 * actions and the progress line. Money, photos, activity and notes have their
 * place already and say "Coming soon" until the backend records them.
 */
import { Link, router } from '@inertiajs/react';
import {
    Camera,
    Calculator,
    Download,
    Droplet,
    Eye,
    FileText,
    Home,
    Mail,
    Pencil,
    Phone,
    ReceiptText,
    RotateCcw,
    Ruler,
    ShieldCheck,
    Trash2,
    UserRound,
    Zap,
} from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FilterSelectField, FormAlert } from '@/Components/Forms';
import ImageLightbox from '@/Components/ImageLightbox';
import ImagePreview, { PHOTO_GRID } from '@/Components/ImagePreview';
import NotSet from '@/Components/NotSet';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Tabs, TabsList, TabsPanel, TabsTab } from '@/Components/ui/tabs';
import { Tag } from '@/Components/ui/tag';
import { formatDateTime } from '@/lib/date';
import { formatPhoneDisplay } from '@/lib/phone';
import { cn } from '@/lib/utils';
import { useRecordWrites } from '@/lib/record-writes';
import {
    CLAIMS,
    claimUrl,
    day,
    OUTLINE_ACCENT,
    scopeSheetUrl,
    SIGNER_ROLES,
    type ClaimDetail,
} from '../definitions';
import { estimateUrl } from '@/Modules/Estimates/definitions';
import { invoiceUrl } from '@/Modules/Invoices/definitions';
import { searchClaimOptions } from '../hooks/claimRequests';
import { useClaimDocuments } from '../hooks/useClaimDocuments';
import ClaimIcon from './ClaimIcon';
import ClaimProgress from './ClaimProgress';
import ClaimSection from './ClaimSection';
import StatusBadge from './StatusBadge';

export interface ClaimShowProps {
    claim: ClaimDetail;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
    /** Claim managers: also who may ask for a missing agreement. */
    canAssignPublicAdjuster: boolean;
    /** Whether this person opens the claim's scope sheet. */
    canViewScopeSheet?: boolean;
    /** The scope sheet's photo of the front of the house. */
    propertyPhotoUrl?: string | null;
    /** The photos of its affected areas, in the order of the areas. */
    scopeSheetPhotos?: readonly string[];
    /** When its PDF was written; null before the sheet is registered. */
    scopeSheetRegisteredAt?: string | null;
    /** How many estimates the claim has; null when this person may not list them. */
    estimateCount?: number | null;
    latestEstimateUuid?: string | null;
    /** Whether one of them is approved. */
    estimateApproved?: boolean;
    canCreateEstimate?: boolean;
    /** The scope sheet is registered, so an estimate may be created. */
    estimateReady?: boolean;
    /** How many invoices the claim has; null when this person may not list them. */
    invoiceCount?: number | null;
    latestInvoiceUuid?: string | null;
    /** Whether one of them was sent or paid. */
    invoiceIssued?: boolean;
    canCreateInvoice?: boolean;
    /** An estimate is approved, so it may be invoiced. */
    invoiceReady?: boolean;
}

const MUTED = 'text-surface-600 dark:text-surface-300';
const CONTACT =
    'flex items-center gap-2 rounded-sm transition-colors duration-150 hover:text-aq-accent-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none';

/** Filled pills instead of the underline strip; the selected one is the primary action blue. */
const PILL =
    'mb-0 rounded-xl border border-aq-content-line bg-surface-100 py-2.5 text-surface-900 aria-selected:border-transparent aria-selected:bg-aq-action aria-selected:text-aq-action-ink data-active:border-transparent data-active:bg-aq-action data-active:text-aq-action-ink dark:bg-surface-800 dark:text-surface-200 dark:aria-selected:bg-aq-action dark:aria-selected:text-aq-action-ink dark:data-active:bg-aq-action dark:data-active:text-aq-action-ink';

/** Figures the backend does not record yet. */
const MONEY = ['Estimate amount', 'Invoiced', 'Balance'] as const;

const LATER_TABS = [
    { value: 'activity', label: 'Activity log' },
    { value: 'notes', label: 'Notes' },
] as const;

const searchAdjusters = (query: string, signal: AbortSignal) =>
    searchClaimOptions('public-adjusters', query, signal);

const roleName = (role: string | null): string =>
    SIGNER_ROLES.find((signer) => signer.value === role)?.label ?? 'Owner';

function Line({ label, value }: { label: string; value: string | null | undefined }) {
    return (
        <p className="text-sm wrap-anywhere">
            <span className={MUTED}>{label}: </span>
            <span className="font-semibold text-surface-900 dark:text-surface-0">
                {value === null || value === undefined || value === '' ? <NotSet /> : value}
            </span>
        </p>
    );
}

function DamagePhotos({ photos }: { photos: readonly string[] }) {
    const [viewing, setViewing] = useState<number | null>(null);

    return (
        <>
            <ul className={PHOTO_GRID}>
                {photos.map((photo, index) => (
                    <li key={photo}>
                        <ImagePreview
                            src={photo}
                            alt={`Damage ${index + 1}`}
                            viewLabel={`View damage photo ${index + 1}`}
                            onView={() => setViewing(index)}
                        />
                    </li>
                ))}
            </ul>
            <ImageLightbox
                images={photos.map((url, index) => ({ url, alt: `Damage ${index + 1}` }))}
                title="Damage photos"
                index={viewing}
                onIndexChange={setViewing}
                onRetry={() => router.reload()}
            />
        </>
    );
}

export default function ClaimShow({
    claim,
    canUpdate,
    canDelete,
    canRestore,
    canAssignPublicAdjuster,
    canViewScopeSheet = false,
    propertyPhotoUrl = null,
    scopeSheetPhotos = [],
    scopeSheetRegisteredAt = null,
    estimateCount = null,
    latestEstimateUuid = null,
    estimateApproved = false,
    canCreateEstimate = false,
    estimateReady = false,
    invoiceCount = null,
    latestInvoiceUuid = null,
    invoiceIssued = false,
    canCreateInvoice = false,
    invoiceReady = false,
}: ClaimShowProps) {
    const { summary } = claim;
    const writes = useRecordWrites(claimUrl, CLAIMS.singular);
    const documents = useClaimDocuments(summary.uuid, {
        agreement: claim.agreement_ready,
        'public-adjuster': claim.public_adjuster?.document_ready ?? false,
    });
    const [deleting, setDeleting] = useState(false);
    const [removed, setRemoved] = useState(false);
    // Delete and Restore take their own button away: focus lands on the claim's name.
    const headingRef = useRef<HTMLHeadingElement>(null);
    const estimateHintId = useId();
    const invoiceHintId = useId();
    const focusHeading = (): void => headingRef.current?.focus();
    const [adjuster, setAdjuster] = useState<string | null>(null);

    const scopeSheetLink = canViewScopeSheet ? scopeSheetUrl(summary.uuid) : null;
    // One estimate opens directly; several open the list of this claim.
    const estimatesLink =
        estimateCount === null || estimateCount === 0
            ? null
            : estimateCount === 1 && latestEstimateUuid !== null
              ? estimateUrl(latestEstimateUuid)
              : estimateUrl(undefined, `?filter[claim]=${summary.uuid}`);
    const invoicesLink =
        invoiceCount === null || invoiceCount === 0
            ? null
            : invoiceCount === 1 && latestInvoiceUuid !== null
              ? invoiceUrl(latestInvoiceUuid)
              : invoiceUrl(undefined, `?filter[claim]=${summary.uuid}`);
    const others = claim.signers.filter((signer) => !signer.is_claimant);
    const notes = [
        ['Description of loss', claim.description_of_loss],
        ['Damage description', claim.damage_description],
        ['Scope of work', claim.scope_of_work],
    ].filter((note): note is [string, string] => note[1] !== null && note[1] !== '');

    const agreementAction = claim.agreement_ready ? (
        <Button
            variant="outline"
            className={OUTLINE_ACCENT}
            disabled={documents.pending}
            onClick={() => documents.download('agreement')}
        >
            <Download className="size-4" aria-hidden="true" />
            Download agreement
        </Button>
    ) : canAssignPublicAdjuster ? (
        <Button
            variant="outline"
            className={OUTLINE_ACCENT}
            disabled={documents.pending || documents.waitingFor === 'agreement'}
            onClick={documents.requestAgreement}
        >
            <FileText className="size-4" aria-hidden="true" />
            Generate agreement
        </Button>
    ) : (
        <p className={`text-sm ${MUTED}`}>The agreement is not ready yet.</p>
    );

    return (
        <div className="flex flex-col gap-4">
            <Card>
                <CardContent className="flex flex-wrap items-center gap-6">
                    <span
                        aria-hidden="true"
                        className="relative grid size-24 shrink-0 place-items-center rounded-full bg-aq-accent/15 text-aq-accent-text dark:text-surface-0"
                    >
                        <ClaimIcon icon={Home} className="size-12" />
                        <Droplet className="absolute right-5 bottom-5 size-6 fill-aq-accent-deep stroke-aq-card dark:fill-aq-accent" />
                    </span>
                    <div className="flex min-w-0 flex-1 flex-col items-start gap-1.5">
                        <h2
                            ref={headingRef}
                            tabIndex={-1}
                            className="rounded-sm text-2xl font-bold wrap-anywhere text-surface-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-focus motion-reduce:transition-none dark:text-surface-0"
                        >
                            Claim #{summary.claim_internal_id}
                        </h2>
                        <div className="flex flex-wrap gap-2">
                            <StatusBadge
                                label={summary.claim_status.label}
                                color={summary.claim_status_color}
                            />
                            {summary.deleted_at === null ? null : (
                                <Tag variant="destructive" className="tracking-normal normal-case">
                                    Deleted
                                </Tag>
                            )}
                        </div>
                        <p className={`text-xs ${MUTED}`}>
                            Submitted: {formatDateTime(summary.created_at) || '—'} · Last updated:{' '}
                            {formatDateTime(summary.updated_at) || '—'}
                        </p>
                    </div>
                    <dl className="grid w-full grid-cols-3 divide-x divide-aq-content-line text-center xl:w-auto">
                        {MONEY.map((label) => (
                            <div key={label} className="flex flex-col-reverse px-6">
                                <dt className={`text-xs ${MUTED}`}>{label}</dt>
                                <dd className="text-xl font-bold text-surface-900 dark:text-surface-0">
                                    <span aria-hidden="true">—</span>
                                    <span className="sr-only">Coming soon</span>
                                </dd>
                            </div>
                        ))}
                    </dl>
                </CardContent>
            </Card>

            <FormAlert message={writes.writeError ?? documents.failure} />
            {/* Kept in the page while empty, so that its first message is announced. */}
            <p role="status" className={documents.progress === '' ? 'sr-only' : `text-sm ${MUTED}`}>
                {documents.progress}
            </p>

            <Tabs defaultValue="overview" className="gap-4">
                <TabsList aria-label="Claim sections" className="gap-1.5 border-b-0">
                    <TabsTab value="overview" className={PILL}>
                        Overview
                    </TabsTab>
                    <TabsTab value="documents" className={PILL}>
                        Documents
                    </TabsTab>
                    <TabsTab value="photos" className={PILL}>
                        Photos
                    </TabsTab>
                    {LATER_TABS.map((tab) => (
                        <TabsTab key={tab.value} value={tab.value} className={PILL}>
                            {tab.label}
                        </TabsTab>
                    ))}
                </TabsList>

                <TabsPanel value="overview" padded={false} className="gap-4">
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <ClaimSection icon={UserRound} title="Customer" fill>
                            <div className="flex flex-col gap-2 text-sm">
                                <p className="font-bold wrap-anywhere">
                                    {summary.customer?.label ?? <NotSet />}
                                </p>
                                {claim.customer_email === null ? null : (
                                    <a href={`mailto:${claim.customer_email}`} className={CONTACT}>
                                        <ClaimIcon icon={Mail} className="size-4 shrink-0" />
                                        <span className="min-w-0 wrap-anywhere">
                                            {claim.customer_email}
                                        </span>
                                    </a>
                                )}
                                {claim.customer_cell_phone === null ? null : (
                                    <a
                                        href={`tel:${claim.customer_cell_phone}`}
                                        className={CONTACT}
                                    >
                                        <ClaimIcon icon={Phone} className="size-4 shrink-0" />
                                        {formatPhoneDisplay(claim.customer_cell_phone, 'US')}
                                    </a>
                                )}
                                {others.map((signer) => (
                                    <Line
                                        key={signer.customer_uuid}
                                        label={roleName(signer.role)}
                                        value={signer.name}
                                    />
                                ))}
                            </div>
                        </ClaimSection>

                        <ClaimSection icon={Home} title="Property" fill>
                            <div className="flex flex-1 flex-col gap-2">
                                <p className="text-sm font-semibold wrap-anywhere">
                                    {summary.property.label}
                                </p>
                                {/* Fills what the row leaves, so it never makes the card taller. */}
                                <div className="relative min-h-24 flex-1">
                                    <img
                                        src={propertyPhotoUrl ?? '/img/house.webp'}
                                        alt={
                                            propertyPhotoUrl === null ? '' : 'Front of the property'
                                        }
                                        width={480}
                                        height={300}
                                        className={cn(
                                            'absolute inset-0 size-full rounded-lg object-cover',
                                            propertyPhotoUrl === null &&
                                                'dark:opacity-75 dark:brightness-75',
                                        )}
                                    />
                                </div>
                            </div>
                        </ClaimSection>

                        <ClaimSection icon={ShieldCheck} title="Insurance" fill>
                            <div className="flex flex-col gap-1.5">
                                <p className="text-sm font-bold wrap-anywhere">
                                    {summary.insurance_company?.label ?? <NotSet />}
                                </p>
                                <Line label="Policy #" value={summary.policy_number} />
                                <Line label="Claim #" value={summary.claim_number} />
                                <Line label="Adjuster" value={claim.public_adjuster?.name} />
                            </div>
                        </ClaimSection>

                        <ClaimSection icon={FileText} title="Claim details" fill>
                            <div className="flex flex-col gap-1.5">
                                <Line label="Type" value={summary.type_damage.label} />
                                <Line label="Loss date" value={day(summary.date_of_loss)} />
                                <Line
                                    label="Cause"
                                    value={claim.causes_of_loss
                                        .map((cause) => cause.label)
                                        .join(', ')}
                                />
                                <Line label="Claim date" value={day(claim.claim_date)} />
                            </div>
                        </ClaimSection>
                    </div>

                    <ClaimSection icon={Droplet} title="More details">
                        <div className="grid gap-x-6 gap-y-2 sm:grid-cols-2 lg:grid-cols-3">
                            <Line label="Work date" value={day(claim.work_date)} />
                            <Line label="Floors" value={claim.number_of_floors?.toString()} />
                            <Line label="Referred by" value={summary.referred_by.label} />
                            <Line label="Public company" value={claim.public_company?.label} />
                            <Line label="Mortgage" value={claim.mortgage_company?.label} />
                            <Line
                                label="Alliances"
                                value={claim.alliances
                                    .map((row) => row.alliance_company.label)
                                    .join(', ')}
                            />
                        </div>
                        {notes.length === 0 ? null : (
                            <dl className="grid gap-4 md:grid-cols-3">
                                {notes.map(([label, text]) => (
                                    <div key={label}>
                                        <dt className={`text-xs ${MUTED}`}>{label}</dt>
                                        <dd className="text-sm font-semibold wrap-anywhere whitespace-pre-line">
                                            {text}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </ClaimSection>

                    <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                        <ClaimSection
                            icon={Camera}
                            title="Claim photos"
                            description={
                                scopeSheetPhotos.length === 0
                                    ? 'Taken with the scope sheet.'
                                    : undefined
                            }
                            fill
                        >
                            {scopeSheetPhotos.length === 0 ? (
                                <div
                                    className="grid grid-cols-2 gap-3 sm:grid-cols-4"
                                    aria-hidden="true"
                                >
                                    {['one', 'two', 'three', 'four'].map((slot) => (
                                        <span
                                            key={slot}
                                            className="grid aspect-[3/2] place-items-center rounded-lg border border-dashed border-aq-content-line text-surface-500 dark:text-surface-300"
                                        >
                                            <Camera className="size-6" />
                                        </span>
                                    ))}
                                </div>
                            ) : (
                                <DamagePhotos photos={scopeSheetPhotos.slice(0, 4)} />
                            )}
                        </ClaimSection>

                        <ClaimSection icon={Zap} title="Quick actions" fill>
                            <div className="flex flex-col gap-2">
                                {scopeSheetLink === null ? null : (
                                    <Button
                                        variant="outline"
                                        className={OUTLINE_ACCENT}
                                        render={<Link href={scopeSheetLink} />}
                                        nativeButton={false}
                                    >
                                        <Ruler className="size-4" aria-hidden="true" />
                                        Scope sheet
                                    </Button>
                                )}
                                {estimatesLink === null ? null : (
                                    <Button
                                        render={<Link href={estimatesLink} />}
                                        nativeButton={false}
                                    >
                                        <Eye className="size-4" aria-hidden="true" />
                                        {estimateCount === 1
                                            ? 'View estimate'
                                            : `View estimates (${estimateCount})`}
                                    </Button>
                                )}
                                {canCreateEstimate && estimateReady ? (
                                    <Button
                                        variant={estimatesLink === null ? 'default' : 'outline'}
                                        className={
                                            estimatesLink === null ? undefined : OUTLINE_ACCENT
                                        }
                                        render={
                                            <Link
                                                href={estimateUrl(
                                                    undefined,
                                                    `/create?claim=${summary.uuid}`,
                                                )}
                                            />
                                        }
                                        nativeButton={false}
                                    >
                                        <Calculator className="size-4" aria-hidden="true" />
                                        {estimatesLink === null
                                            ? 'Generate estimate'
                                            : 'New estimate'}
                                    </Button>
                                ) : null}
                                {canCreateEstimate && !estimateReady ? (
                                    <div className="flex flex-col gap-1">
                                        <Button
                                            disabled
                                            aria-describedby={estimateHintId}
                                            className="bg-surface-200 text-surface-600 disabled:opacity-100 dark:bg-surface-800 dark:text-surface-300"
                                        >
                                            <Calculator className="size-4" aria-hidden="true" />
                                            Generate estimate
                                        </Button>
                                        <p id={estimateHintId} className={`text-xs ${MUTED}`}>
                                            Register the scope sheet to generate the estimate.
                                        </p>
                                    </div>
                                ) : null}
                                {invoicesLink === null ? null : (
                                    <Button
                                        render={<Link href={invoicesLink} />}
                                        nativeButton={false}
                                    >
                                        <Eye className="size-4" aria-hidden="true" />
                                        {invoiceCount === 1
                                            ? 'View invoice'
                                            : `View invoices (${invoiceCount})`}
                                    </Button>
                                )}
                                {canCreateInvoice && invoiceReady ? (
                                    <Button
                                        variant={invoicesLink === null ? 'default' : 'outline'}
                                        className={
                                            invoicesLink === null ? undefined : OUTLINE_ACCENT
                                        }
                                        render={
                                            <Link
                                                href={invoiceUrl(
                                                    undefined,
                                                    `/create?claim=${summary.uuid}`,
                                                )}
                                            />
                                        }
                                        nativeButton={false}
                                    >
                                        <ReceiptText className="size-4" aria-hidden="true" />
                                        {invoicesLink === null ? 'Generate invoice' : 'New invoice'}
                                    </Button>
                                ) : null}
                                {canCreateInvoice && !invoiceReady ? (
                                    <div className="flex flex-col gap-1">
                                        <Button
                                            disabled
                                            aria-describedby={invoiceHintId}
                                            className="bg-surface-200 text-surface-600 disabled:opacity-100 dark:bg-surface-800 dark:text-surface-300"
                                        >
                                            <ReceiptText className="size-4" aria-hidden="true" />
                                            Generate invoice
                                        </Button>
                                        <p id={invoiceHintId} className={`text-xs ${MUTED}`}>
                                            Approve an estimate to generate the invoice.
                                        </p>
                                    </div>
                                ) : null}
                                {agreementAction}
                                {canUpdate ? (
                                    <Button
                                        variant="outline"
                                        className={OUTLINE_ACCENT}
                                        render={<Link href={claimUrl(summary.uuid, '/edit')} />}
                                        nativeButton={false}
                                    >
                                        <Pencil className="size-4" aria-hidden="true" />
                                        Edit claim
                                    </Button>
                                ) : null}
                                {canRestore ? (
                                    <Button
                                        variant="outline"
                                        className={OUTLINE_ACCENT}
                                        disabled={writes.writePending}
                                        onClick={() => writes.restore(summary.uuid, focusHeading)}
                                    >
                                        <RotateCcw className="size-4" aria-hidden="true" />
                                        Restore claim
                                    </Button>
                                ) : null}
                                {canDelete ? (
                                    <Button
                                        variant="ghost"
                                        onClick={() => {
                                            setRemoved(false);
                                            setDeleting(true);
                                        }}
                                    >
                                        <Trash2
                                            className="size-4 text-aq-danger-strong"
                                            aria-hidden="true"
                                        />
                                        Delete claim
                                    </Button>
                                ) : null}
                            </div>
                        </ClaimSection>
                    </div>

                    <ClaimProgress
                        agreementReady={claim.agreement_ready}
                        scopeSheetRegisteredAt={scopeSheetRegisteredAt}
                        estimateCount={estimateCount}
                        estimateApproved={estimateApproved}
                        invoiceCount={invoiceCount}
                        invoiceIssued={invoiceIssued}
                    />
                </TabsPanel>

                <TabsPanel value="documents" padded={false}>
                    <ClaimSection icon={Download} title="Documents">
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="text-sm font-medium">Agreement</span>
                            {agreementAction}
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="text-sm font-medium">
                                Public adjuster: {claim.public_adjuster?.name ?? 'none'}
                            </span>
                            {claim.public_adjuster?.document_ready ? (
                                <Button
                                    variant="outline"
                                    className={OUTLINE_ACCENT}
                                    disabled={documents.pending}
                                    onClick={() => documents.download('public-adjuster')}
                                >
                                    <Download className="size-4" aria-hidden="true" />
                                    Download adjuster document
                                </Button>
                            ) : null}
                        </div>
                        {canAssignPublicAdjuster ? (
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="w-full sm:w-72">
                                    <FilterSelectField
                                        name="public_adjuster_uuid"
                                        label="Assign a public adjuster"
                                        value={adjuster}
                                        onChange={(value) =>
                                            setAdjuster(value === null ? null : String(value))
                                        }
                                        fetcher={searchAdjusters}
                                        placeholder="Choose an adjuster"
                                        emptyText="No adjusters found."
                                    />
                                </div>
                                <Button
                                    disabled={adjuster === null || documents.pending}
                                    onClick={() => {
                                        if (adjuster !== null) {
                                            documents.assignAdjuster(adjuster);
                                        }
                                    }}
                                >
                                    Assign
                                </Button>
                            </div>
                        ) : null}
                    </ClaimSection>
                </TabsPanel>

                <TabsPanel value="photos" padded={false}>
                    <ClaimSection
                        icon={Camera}
                        title="Photos"
                        description={
                            scopeSheetPhotos.length === 0
                                ? 'No area photos yet. They come from the scope sheet.'
                                : 'From the affected areas of the scope sheet.'
                        }
                        action={
                            scopeSheetLink === null ? null : (
                                <Button
                                    variant="outline"
                                    className={OUTLINE_ACCENT}
                                    render={<Link href={scopeSheetLink} />}
                                    nativeButton={false}
                                >
                                    Open scope sheet
                                </Button>
                            )
                        }
                    >
                        {scopeSheetPhotos.length === 0 ? null : (
                            <DamagePhotos photos={scopeSheetPhotos} />
                        )}
                    </ClaimSection>
                </TabsPanel>

                {LATER_TABS.map((tab) => (
                    <TabsPanel key={tab.value} value={tab.value} padded={false}>
                        <Card>
                            <CardContent className="py-10 text-center">
                                <h2 className="text-lg font-bold">{tab.label}</h2>
                                <p className={`text-sm ${MUTED}`}>Coming soon.</p>
                            </CardContent>
                        </Card>
                    </TabsPanel>
                ))}
            </Tabs>

            <CrudDialog
                open={deleting}
                onOpenChange={(open) => {
                    if (!open && !writes.deletePending) {
                        setDeleting(false);
                    }
                }}
                title="Delete claim?"
                description="The claim is soft-deleted and can be restored later."
                confirmLabel="Delete"
                confirmVariant="destructive"
                loading={writes.deletePending}
                confirmDisabled={writes.writePending}
                error={writes.deleteError}
                finalFocus={removed ? headingRef : undefined}
                onConfirm={() =>
                    writes.remove(summary.uuid, () => {
                        setRemoved(true);
                        setDeleting(false);
                    })
                }
            >
                <p className={`text-sm ${MUTED}`}>{summary.claim_internal_id}</p>
            </CrudDialog>
        </div>
    );
}
