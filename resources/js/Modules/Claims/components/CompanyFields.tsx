/**
 * Step 3: the insurance, public adjusting and mortgage companies, all through
 * one dialog, and the alliance companies with their assignment dates.
 */
import { Building2, Handshake, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { DateField, SelectField } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Tag } from '@/Components/ui/tag';
import {
    COMPANY_KINDS,
    OUTLINE_ACCENT,
    SOFT_TAG,
    type CompanyKind,
    type Option,
} from '../definitions';
import type { Alliance } from '../schemas/claim';
import ChoiceRow from './ChoiceRow';
import ClaimSection from './ClaimSection';
import CompanyDialog from './CompanyDialog';
import { firstErrorUnder, type ClaimFormApi } from './formApi';

export default function CompanyFields({
    form,
    errors,
    alliances,
    loading = false,
}: {
    form: ClaimFormApi;
    errors: Partial<Record<string, string>>;
    /** The alliance catalogue. */
    alliances: Option[];
    loading?: boolean;
}) {
    const [picking, setPicking] = useState<CompanyKind | null>(null);
    const { data } = form;

    const setRows = (rows: Alliance[]): void => {
        form.setField('alliances', rows);
    };

    const changeRow = (index: number, patch: Partial<Alliance>): void => {
        setRows(data.alliances.map((row, at) => (at === index ? { ...row, ...patch } : row)));
    };

    return (
        <div className="flex flex-col gap-4">
            <ClaimSection
                icon={Building2}
                title="Companies"
                badge={<Tag className={SOFT_TAG}>Optional</Tag>}
                description="Who insures, adjusts and holds the mortgage. Add any company that is not listed."
            >
                {COMPANY_KINDS.map((kind) => (
                    <ChoiceRow
                        key={kind.key}
                        title={kind.label}
                        name={data[kind.key]?.label ?? null}
                        detail={data[kind.key]?.draft?.phone}
                        isNew={data[kind.key] !== null && data[kind.key]?.draft !== null}
                        error={
                            firstErrorUnder(errors, kind.key) ??
                            firstErrorUnder(errors, `${kind.key}_uuid`)
                        }
                        field={`${kind.key}_uuid`}
                        onChoose={() => setPicking(kind)}
                        onRemove={() => {
                            form.setField(kind.key, null);
                            form.clearErrors([kind.key, `${kind.key}_uuid`]);
                        }}
                    />
                ))}
            </ClaimSection>

            <ClaimSection
                icon={Handshake}
                title="Alliance companies"
                badge={<Tag className={SOFT_TAG}>Optional</Tag>}
                description="Partners working the claim, and when they were assigned."
            >
                {data.alliances.map((row, index) => (
                    <div
                        // Rows are added and removed at will; the chosen company is not yet unique.
                        // oxlint-disable-next-line react/no-array-index-key
                        key={index}
                        role="group"
                        aria-label={`Alliance ${index + 1}`}
                        className="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto]"
                    >
                        <SelectField
                            name={`alliances.${index}.alliance_company_uuid`}
                            label="Alliance company"
                            value={row.alliance_company_uuid || null}
                            options={alliances}
                            onChange={(value) =>
                                changeRow(index, { alliance_company_uuid: value ?? '' })
                            }
                            error={form.errorFor(`alliances.${index}.alliance_company_uuid`)}
                            placeholder={loading ? 'Loading…' : 'Choose a company'}
                            disabled={form.disabled}
                            required
                        />
                        <DateField
                            name={`alliances.${index}.assignment_date`}
                            label="Assignment date"
                            value={row.assignment_date}
                            onChange={(value) => changeRow(index, { assignment_date: value ?? '' })}
                            error={form.errorFor(`alliances.${index}.assignment_date`)}
                            disabled={form.disabled}
                            required
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="sm:mt-6"
                            aria-label={`Remove alliance ${index + 1}`}
                            onClick={() => {
                                setRows(data.alliances.filter((_, at) => at !== index));
                                form.clearErrors(['alliances']);
                            }}
                        >
                            <Trash2 className="size-4 text-aq-danger-strong" aria-hidden="true" />
                        </Button>
                    </div>
                ))}
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        className={OUTLINE_ACCENT}
                        onClick={() =>
                            setRows([
                                ...data.alliances,
                                { alliance_company_uuid: '', assignment_date: '' },
                            ])
                        }
                    >
                        <Plus className="size-4" aria-hidden="true" />
                        Add alliance company
                    </Button>
                </div>
            </ClaimSection>

            {picking === null ? null : (
                <CompanyDialog
                    kind={picking}
                    current={data[picking.key]}
                    onPick={(company) => {
                        form.setField(picking.key, company);
                        form.clearErrors([picking.key, `${picking.key}_uuid`]);
                        setPicking(null);
                    }}
                    onClose={() => setPicking(null)}
                />
            )}
        </div>
    );
}
