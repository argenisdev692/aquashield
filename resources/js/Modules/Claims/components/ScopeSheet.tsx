/**
 * The scope sheet of one claim: property photos, affected areas, then review and
 * register. Each change is saved as it is made, so an inspector can leave and
 * come back; registering prints the PDF of what the sheet holds.
 */
import { router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Camera,
    ClipboardCheck,
    Download,
    Home,
    Ruler,
    Trash2,
} from 'lucide-react';
import { Activity, useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FormAlert, TextareaField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { formatDateTime } from '@/lib/date';
import { useUnsavedChangesWarning } from '@/lib/forms';
import {
    OUTLINE_ACCENT,
    SCOPE_SHEET_STEPS,
    scopeSheetUrl,
    SOFT_TAG,
    type Option,
} from '../definitions';
import {
    useScopeSheetPdf,
    useScopeSheetWrites,
    type ScopeSheetWrites,
} from '../hooks/useScopeSheet';
import ClaimSection from './ClaimSection';
import ClaimStepper from './ClaimStepper';
import ScopeSheetAlbum from './ScopeSheetAlbum';
import ScopeSheetAreas from './ScopeSheetAreas';

type Sheet = Modules.ScopeSheets.Data.ScopeSheetData;
type Page = Modules.ScopeSheets.Data.ScopeSheetPageData;

export interface ScopeSheetProps {
    page: Page;
    sheet: Sheet | null;
    zoneOptions: Option[];
    canCreate: boolean;
    canUpdate: boolean;
    canDelete: boolean;
}

const MUTED = 'text-surface-600 dark:text-surface-300';
const DESCRIPTION_MAX = 255;
const START = 'start';
const DELETE = 'delete';
const DESCRIPTION = 'description';

export default function ScopeSheet(props: ScopeSheetProps) {
    const writes = useScopeSheetWrites();

    return props.sheet === null ? (
        <Start page={props.page} canCreate={props.canCreate} writes={writes} />
    ) : (
        <Editor {...props} sheet={props.sheet} writes={writes} />
    );
}

function Start({
    page,
    canCreate,
    writes,
}: {
    page: Page;
    canCreate: boolean;
    writes: ScopeSheetWrites;
}) {
    const [description, setDescription] = useState('');

    if (!canCreate) {
        return (
            <Card>
                <CardContent className="py-10 text-center">
                    <h2 className="text-lg font-bold">No scope sheet yet</h2>
                    <p className={`text-sm ${MUTED}`}>This claim has not been inspected.</p>
                </CardContent>
            </Card>
        );
    }

    return (
        <ClaimSection
            icon={ClipboardCheck}
            title="Start the scope sheet"
            description="Photograph the property, record the affected areas, then register it to get the PDF."
        >
            <FormAlert message={writes.failure?.message} />
            <TextareaField
                label="Description"
                name="description"
                value={description}
                onChange={setDescription}
                rows={3}
                maxLength={DESCRIPTION_MAX}
                placeholder="Optional summary printed under the claim information"
            />
            <div>
                <Button
                    size="lg"
                    disabled={writes.busy !== null}
                    onClick={() => {
                        writes.run(START, (options) =>
                            router.post(scopeSheetUrl(page.claim_uuid), { description }, options),
                        );
                    }}
                >
                    Start scope sheet
                    <ArrowRight className="size-4" aria-hidden="true" />
                </Button>
            </div>
        </ClaimSection>
    );
}

function Editor({
    page,
    sheet,
    zoneOptions,
    canUpdate,
    canDelete,
    writes,
}: ScopeSheetProps & { sheet: Sheet; writes: ScopeSheetWrites }) {
    const last = SCOPE_SHEET_STEPS.length - 1;
    const [current, setCurrent] = useState(0);
    // A sheet that already has areas has been through the steps.
    const [reached, setReached] = useState(() => (sheet.zones.length > 0 ? last : 0));
    const [deleting, setDeleting] = useState(false);
    const [draft, setDraft] = useState<string | null>(null);
    const pdf = useScopeSheetPdf(page.claim_uuid, sheet.pdf_current);
    const description = draft ?? sheet.description ?? '';
    const dirty = description !== (sheet.description ?? '');
    const presentation = scopeSheetUrl(page.claim_uuid, '/presentation-photos');
    const areaPhotos = sheet.zones.reduce((sum, area) => sum + area.photos.length, 0);

    useUnsavedChangesWarning(dirty);

    const open = (index: number): void => {
        setCurrent(index);
        setReached((furthest) => Math.max(furthest, index));
    };

    const download =
        sheet.registered_at === null ? null : (
            <Button
                variant="outline"
                className={OUTLINE_ACCENT}
                disabled={pdf.pending}
                onClick={pdf.download}
            >
                <Download className="size-4" aria-hidden="true" />
                Download PDF
            </Button>
        );

    return (
        <div className="flex flex-col gap-4">
            <Card>
                <CardContent className="flex flex-wrap items-center gap-4">
                    <div className="flex min-w-0 flex-1 flex-col items-start gap-1">
                        <h2 className="text-xl font-bold wrap-anywhere">
                            Claim #{page.claim_reference}
                        </h2>
                        <p className="text-sm font-semibold wrap-anywhere">{page.claimant_name}</p>
                        <p className={`text-sm wrap-anywhere ${MUTED}`}>{page.address}</p>
                        <div className="flex flex-wrap items-center gap-2 pt-1">
                            {sheet.registered_at === null ? (
                                <Tag className={SOFT_TAG}>Draft</Tag>
                            ) : sheet.pdf_current ? (
                                <Tag className={SOFT_TAG}>
                                    Registered {formatDateTime(sheet.registered_at)}
                                </Tag>
                            ) : (
                                <Tag variant="destructive" className="tracking-normal normal-case">
                                    Changes not in the PDF
                                </Tag>
                            )}
                            <span className={`text-xs ${MUTED}`}>
                                Started by {sheet.created_by}
                            </span>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {download}
                        {canDelete ? (
                            <Button variant="ghost" onClick={() => setDeleting(true)}>
                                <Trash2
                                    className="size-4 text-aq-danger-strong"
                                    aria-hidden="true"
                                />
                                Delete
                            </Button>
                        ) : null}
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardContent>
                    <ClaimStepper
                        steps={SCOPE_SHEET_STEPS}
                        label="Scope sheet steps"
                        current={current}
                        reached={canUpdate ? reached : last}
                        onSelect={open}
                    />
                </CardContent>
            </Card>

            <FormAlert
                message={
                    pdf.failure ??
                    (writes.failure?.section === DELETE ? writes.failure.message : null)
                }
            />
            {/* Kept in the page while empty, so that its first message is announced. */}
            <p role="status" className={pdf.progress === '' ? 'sr-only' : `text-sm ${MUTED}`}>
                {pdf.progress}
            </p>

            <Activity mode={current === 0 ? 'visible' : 'hidden'}>
                <div className="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                    <ClaimSection
                        icon={Home}
                        title="Front of the house"
                        description="The first photo is the cover of the PDF."
                        fill
                    >
                        <ScopeSheetAlbum
                            name="Front of the house"
                            photos={sheet.front_house_photos}
                            max={page.max_front_house_photos}
                            batch={page.max_upload_batch}
                            url={`${presentation}/front_house`}
                            writes={writes}
                            canEdit={canUpdate}
                        />
                    </ClaimSection>
                    <ClaimSection
                        icon={Camera}
                        title="House number"
                        description="One photo that shows the address."
                        fill
                    >
                        <ScopeSheetAlbum
                            name="House number"
                            photos={sheet.house_number_photos}
                            max={page.max_house_number_photos}
                            batch={page.max_upload_batch}
                            url={`${presentation}/house_number`}
                            writes={writes}
                            canEdit={canUpdate}
                        />
                    </ClaimSection>
                </div>
            </Activity>

            <Activity mode={current === 1 ? 'visible' : 'hidden'}>
                <ScopeSheetAreas
                    page={page}
                    zones={sheet.zones}
                    zoneOptions={zoneOptions}
                    writes={writes}
                    canEdit={canUpdate}
                />
            </Activity>

            <Activity mode={current === last ? 'visible' : 'hidden'}>
                <ClaimSection icon={Ruler} title="Review">
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {[
                            ['Front photos', sheet.front_house_photos.length],
                            ['House number', sheet.house_number_photos.length],
                            ['Affected areas', sheet.zones.length],
                            ['Area photos', areaPhotos],
                        ].map(([label, value]) => (
                            <div
                                key={label}
                                className="flex flex-col-reverse rounded-lg border border-aq-content-line p-3"
                            >
                                <dt className={`text-xs ${MUTED}`}>{label}</dt>
                                <dd className="text-2xl font-bold">{value}</dd>
                            </div>
                        ))}
                    </dl>
                    {sheet.zones.length === 0 ? null : (
                        <ol className="flex flex-col divide-y divide-aq-content-line text-sm">
                            {sheet.zones.map((area) => (
                                <li key={area.uuid} className="flex justify-between gap-3 py-2">
                                    <span className="font-semibold">
                                        {area.position}. {area.zone_name}
                                    </span>
                                    <span className={MUTED}>
                                        {area.photos.length}{' '}
                                        {area.photos.length === 1 ? 'photo' : 'photos'}
                                        {area.notes === null ? '' : ' · notes'}
                                    </span>
                                </li>
                            ))}
                        </ol>
                    )}
                    {sheet.front_house_photos.length === 0 ? (
                        <p className={`text-sm ${MUTED}`}>
                            Without a front photo the PDF has no cover picture.
                        </p>
                    ) : null}
                    {canUpdate ? (
                        <>
                            <FormAlert
                                message={
                                    writes.failure?.section === DESCRIPTION
                                        ? writes.failure.message
                                        : null
                                }
                            />
                            <TextareaField
                                label="Description"
                                name="description"
                                value={description}
                                onChange={setDraft}
                                rows={3}
                                maxLength={DESCRIPTION_MAX}
                            />
                            <div className="flex flex-wrap gap-2">
                                {dirty ? (
                                    <Button
                                        variant="outline"
                                        className={OUTLINE_ACCENT}
                                        disabled={writes.busy !== null}
                                        onClick={() => {
                                            writes.run(
                                                DESCRIPTION,
                                                (options) =>
                                                    router.patch(
                                                        scopeSheetUrl(page.claim_uuid),
                                                        { description },
                                                        options,
                                                    ),
                                                () => setDraft(null),
                                            );
                                        }}
                                    >
                                        Save description
                                    </Button>
                                ) : null}
                                <Button
                                    disabled={
                                        sheet.zones.length === 0 ||
                                        dirty ||
                                        writes.busy !== null ||
                                        pdf.pending ||
                                        pdf.waiting
                                    }
                                    onClick={pdf.register}
                                >
                                    <ClipboardCheck className="size-4" aria-hidden="true" />
                                    {sheet.registered_at === null
                                        ? 'Register scope sheet'
                                        : 'Register again'}
                                </Button>
                                {download}
                            </div>
                            {sheet.zones.length === 0 ? (
                                <p className={`text-sm ${MUTED}`}>
                                    Add at least one affected area to register.
                                </p>
                            ) : null}
                        </>
                    ) : null}
                </ClaimSection>
            </Activity>

            <div className="flex justify-between gap-2 border-t border-aq-content-line pt-4">
                <Button
                    variant="outline"
                    size="lg"
                    className={OUTLINE_ACCENT}
                    disabled={current === 0}
                    onClick={() => open(current - 1)}
                >
                    <ArrowLeft className="size-4" aria-hidden="true" />
                    Back
                </Button>
                {current === last ? null : (
                    <Button size="lg" onClick={() => open(current + 1)}>
                        Continue
                        <ArrowRight className="size-4" aria-hidden="true" />
                    </Button>
                )}
            </div>

            <CrudDialog
                open={deleting}
                onOpenChange={(next) => {
                    if (!next) {
                        setDeleting(false);
                    }
                }}
                title="Delete scope sheet?"
                description="Its photos, areas and PDF are deleted for good."
                confirmLabel="Delete"
                confirmVariant="destructive"
                confirmDisabled={writes.busy !== null}
                onConfirm={() => {
                    setDeleting(false);
                    writes.run(DELETE, (options) =>
                        router.delete(scopeSheetUrl(page.claim_uuid), options),
                    );
                }}
            >
                <p className={`text-sm ${MUTED}`}>Claim #{page.claim_reference}</p>
            </CrudDialog>
        </div>
    );
}
