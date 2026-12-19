/**
 * The affected areas, in the order they print: add one from the zone catalogue,
 * write its notes, add its photos, move it or take it off.
 */
import { router } from '@inertiajs/react';
import { Plus, Ruler, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CrudDialog } from '@/Components/DataTable';
import { FormAlert, SelectField, SortableList, TextareaField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import { useUnsavedChangesWarning } from '@/lib/forms';
import { OUTLINE_ACCENT, scopeSheetUrl, SOFT_TAG, type Option } from '../definitions';
import type { ScopeSheetWrites } from '../hooks/useScopeSheet';
import ClaimIcon from './ClaimIcon';
import ClaimSection from './ClaimSection';
import ScopeSheetAlbum from './ScopeSheetAlbum';

type Zone = Modules.ScopeSheets.Data.ScopeSheetZoneData;
type Page = Modules.ScopeSheets.Data.ScopeSheetPageData;

const NOTES_MAX = 2000;

const ADD = 'add-area';
/** Moving or removing an area. */
const LIST = 'areas';

interface ScopeSheetAreasProps {
    page: Page;
    zones: Zone[];
    zoneOptions: Option[];
    writes: ScopeSheetWrites;
    canEdit: boolean;
}

export default function ScopeSheetAreas({
    page,
    zones,
    zoneOptions,
    writes,
    canEdit,
}: ScopeSheetAreasProps) {
    const base = scopeSheetUrl(page.claim_uuid, '/zones');
    const [zone, setZone] = useState<string | null>(null);
    const [notes, setNotes] = useState('');
    const [removing, setRemoving] = useState<Zone | null>(null);
    const busy = writes.busy !== null;
    const full = zones.length >= page.max_zones;

    // The arrangement on its way to the server, or the server's own.
    const [order, setOrder] = useState<readonly string[] | null>(null);
    const arranged =
        order === null ? zones : order.flatMap((uuid) => zones.find((a) => a.uuid === uuid) ?? []);
    const rows = arranged.map((area) => ({ id: area.uuid, area }));

    const arrange = (next: ReadonlyArray<{ id: string }>): void => {
        const uuids = next.map((row) => row.id);
        const started = writes.run(
            LIST,
            (options) => router.put(`${base}/order`, { uuids }, options),
            undefined,
            // Saved: the props carry this order. Refused: show the server's.
            () => setOrder(null),
        );

        if (started) {
            setOrder(uuids);
        }
    };

    return (
        <div className="flex flex-col gap-4">
            {canEdit ? (
                <ClaimSection
                    icon={Plus}
                    title="Add an affected area"
                    description="Areas print in this order, each with its photos and notes."
                >
                    <FormAlert
                        message={writes.failure?.section === ADD ? writes.failure.message : null}
                    />
                    <div className="grid gap-3 lg:grid-cols-[16rem_minmax(0,1fr)_auto] lg:items-end">
                        <SelectField
                            label="Area"
                            name="zone_uuid"
                            value={zone}
                            onChange={setZone}
                            options={zoneOptions}
                            placeholder="Choose a zone"
                            disabled={full}
                        />
                        <TextareaField
                            label="Notes"
                            name="new_area_notes"
                            value={notes}
                            onChange={setNotes}
                            rows={2}
                            maxLength={NOTES_MAX}
                            placeholder="Optional"
                            disabled={full}
                        />
                        <Button
                            disabled={busy || full || zone === null}
                            onClick={() => {
                                writes.run(
                                    ADD,
                                    (options) =>
                                        router.post(base, { zone_uuid: zone, notes }, options),
                                    () => {
                                        setZone(null);
                                        setNotes('');
                                    },
                                );
                            }}
                        >
                            <Plus className="size-4" aria-hidden="true" />
                            Add area
                        </Button>
                    </div>
                    {zoneOptions.length === 0 ? (
                        <p className="text-sm text-surface-600 dark:text-surface-300">
                            No zones are set up yet. Ask an administrator to add them under Zones.
                        </p>
                    ) : null}
                    {full ? (
                        <p className="text-sm text-surface-600 dark:text-surface-300">
                            A scope sheet holds at most {page.max_zones} areas.
                        </p>
                    ) : null}
                </ClaimSection>
            ) : null}

            <FormAlert message={writes.failure?.section === LIST ? writes.failure.message : null} />

            {zones.length === 0 ? (
                <p className="rounded-xl border border-dashed border-aq-content-line py-10 text-center text-sm text-surface-600 dark:text-surface-300">
                    No affected areas yet.
                </p>
            ) : canEdit ? (
                <SortableList
                    items={rows}
                    layout="stack"
                    disabled={busy}
                    label="Affected areas"
                    itemLabel={({ area }) => `${area.zone_name}, area ${area.position}`}
                    onChange={arrange}
                    renderHeader={({ area }) => <AreaHeading area={area} />}
                    renderActions={({ area }) => (
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={`Remove ${area.zone_name}, area ${area.position}`}
                            disabled={busy}
                            onClick={() => setRemoving(area)}
                        >
                            <Trash2 className="size-4 text-aq-danger-strong" aria-hidden="true" />
                        </Button>
                    )}
                    renderItem={({ area }) => (
                        <AreaBody
                            // New notes from the server replace the draft.
                            key={area.notes ?? ''}
                            area={area}
                            page={page}
                            writes={writes}
                            canEdit
                        />
                    )}
                />
            ) : (
                zones.map((area) => (
                    <Card key={area.uuid}>
                        <CardContent className="flex flex-col gap-4">
                            <AreaHeading area={area} />
                            <AreaBody area={area} page={page} writes={writes} canEdit={false} />
                        </CardContent>
                    </Card>
                ))
            )}

            <CrudDialog
                open={removing !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setRemoving(null);
                    }
                }}
                title="Remove area?"
                description="Its photos and notes are deleted from the scope sheet."
                confirmLabel="Remove"
                confirmVariant="destructive"
                confirmDisabled={busy}
                onConfirm={() => {
                    const area = removing;
                    setRemoving(null);

                    if (area !== null) {
                        writes.run(LIST, (options) =>
                            router.delete(`${base}/${area.uuid}`, options),
                        );
                    }
                }}
            >
                <p className="text-sm">{removing?.zone_name}</p>
            </CrudDialog>
        </div>
    );
}

function AreaHeading({ area }: { area: Zone }) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            <ClaimIcon icon={Ruler} className="size-5 shrink-0" />
            <h2 className="text-lg font-bold wrap-anywhere text-surface-900 dark:text-surface-0">
                {String(area.position).padStart(2, '0')} · {area.zone_name}
            </h2>
            <Tag className={SOFT_TAG}>
                {area.photos.length} {area.photos.length === 1 ? 'photo' : 'photos'}
            </Tag>
        </div>
    );
}

function AreaBody({
    area,
    page,
    writes,
    canEdit,
}: {
    area: Zone;
    page: Page;
    writes: ScopeSheetWrites;
    canEdit: boolean;
}) {
    const url = scopeSheetUrl(page.claim_uuid, `/zones/${area.uuid}`);
    const [notes, setNotes] = useState(area.notes ?? '');
    const dirty = notes !== (area.notes ?? '');

    useUnsavedChangesWarning(dirty);

    return (
        <div className="flex flex-col gap-4">
            {canEdit ? (
                <>
                    <FormAlert
                        message={writes.failure?.section === url ? writes.failure.message : null}
                    />
                    <TextareaField
                        label={`Notes for ${area.zone_name}`}
                        name={`notes_${area.uuid}`}
                        value={notes}
                        onChange={setNotes}
                        rows={3}
                        maxLength={NOTES_MAX}
                        placeholder="Damage observed, measurements, materials"
                    />
                    {dirty ? (
                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                variant="outline"
                                className={OUTLINE_ACCENT}
                                disabled={writes.busy !== null}
                                onClick={() => {
                                    writes.run(url, (options) =>
                                        router.patch(url, { notes }, options),
                                    );
                                }}
                            >
                                Save notes
                            </Button>
                            <span className="text-sm text-surface-600 dark:text-surface-300">
                                Not saved yet.
                            </span>
                        </div>
                    ) : null}
                </>
            ) : (
                <p className="text-sm whitespace-pre-line">{area.notes ?? 'No notes.'}</p>
            )}
            <ScopeSheetAlbum
                name={area.zone_name}
                photos={area.photos}
                max={page.max_zone_photos}
                batch={page.max_upload_batch}
                url={`${url}/photos`}
                writes={writes}
                canEdit={canEdit}
            />
        </div>
    );
}
