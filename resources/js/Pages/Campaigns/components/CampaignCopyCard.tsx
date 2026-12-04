import { useEffect, useEffectEvent, useState } from 'react';
import CrudDialog from '@/Components/DataTable/CrudDialog';
import {
    AppButton,
    FormErrorSummary,
    TagsField,
    TextareaField,
    TextField,
} from '@/Components/Forms';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import { campaignCopySchema } from '@/Modules/Campaigns/schemas/campaignCopy';
import type { CampaignRow, CampaignStatus } from '@/Modules/Campaigns/types';

type CampaignCopyCardProps = {
    campaign: CampaignRow;
    canEdit: boolean;
    onDirtyChange?: (dirty: boolean) => void;
};

const copyEditableStatuses: ReadonlySet<CampaignStatus> = new Set([
    'draft',
    'script_review',
    'script_approved',
    'assets_review',
    'completed',
    'published',
    'scheduled',
    'failed',
]);

/**
 * The ad copy the approval actually covers. Editing it is a new script
 * revision: the version bumps and both approvals are revoked. A published or
 * scheduled campaign returns to draft, which is why the save is confirmed.
 */
export default function CampaignCopyCard({
    campaign,
    canEdit,
    onDirtyChange,
}: CampaignCopyCardProps) {
    const [confirmSave, setConfirmSave] = useState(false);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const saved = {
        headline: campaign.headline ?? '',
        primary_text: campaign.primaryText ?? '',
        description: campaign.description ?? '',
        call_to_action: campaign.callToAction ?? '',
        hashtags: campaign.hashtags ?? [],
        lead_form_questions: campaign.leadFormQuestions ?? [],
    };
    const form = useZodForm({ initial: saved, schema: campaignCopySchema });

    // Untouched copy follows a regenerated script; typed copy is the user's.
    const savedKey = JSON.stringify(saved);
    const adoptSaved = useEffectEvent(() => {
        if (!form.form.isDirty) {
            form.form.setData(saved);
            form.form.setDefaults(saved);
        }
    });

    useEffect(() => {
        adoptSaved();
    }, [savedKey]);

    useUnsavedChangesWarning(form.form.isDirty);

    const reportDirty = useEffectEvent((dirty: boolean) => onDirtyChange?.(dirty));

    useEffect(() => {
        reportDirty(form.form.isDirty);

        return () => reportDirty(false);
    }, [form.form.isDirty]);

    if (!canEdit || !copyEditableStatuses.has(campaign.status)) {
        return null;
    }

    const returnsToDraft = campaign.status === 'published' || campaign.status === 'scheduled';
    const needsConfirm = campaign.approvedScriptVersion !== null || returnsToDraft;
    const targetStatus = campaign.status === 'draft' || returnsToDraft ? 'draft' : 'script_review';

    const save = (): void => {
        setPending(true);
        setError(null);

        form.form.transform((data) => ({ ...data, status: targetStatus }));
        form.form.put(`/campaigns/${campaign.uuid}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.form.setDefaults();
                setConfirmSave(false);
            },
            onError: (errors) => {
                setError(
                    errors.status ??
                        errors.approval ??
                        Object.values(errors)[0] ??
                        'The copy could not be saved. Try again.',
                );
            },
            onHttpException: (response) => {
                setError(httpErrorCopy(response.status));

                return false;
            },
            onNetworkError: () => {
                setError(NETWORK_ERROR_COPY);

                return false;
            },
            onFinish: () => setPending(false),
        });
    };

    const submit = (): void => {
        setError(null);
        form.submit(() => {
            if (needsConfirm) {
                setConfirmSave(true);

                return;
            }

            save();
        });
    };

    return (
        <Card>
            <CardHeader className="gap-1">
                <CardTitle className="text-base">Ad copy</CardTitle>
                <CardDescription>
                    Saving a change bumps the script version, revokes both approvals and returns the
                    campaign to review.
                    {returnsToDraft ? ' A published or scheduled campaign returns to draft.' : ''}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                    className="flex flex-col gap-3"
                >
                    <FormErrorSummary errors={form.errors} submitAttempts={form.submitAttempts} />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <TextField
                            label="Headline"
                            name={`copy-headline-${campaign.uuid}`}
                            value={form.form.data.headline}
                            onChange={(value) => form.setField('headline', value)}
                            onBlur={() => form.touch('headline')}
                            error={form.errors.headline}
                            required
                            maxLength={255}
                        />
                        <TextField
                            label="Call to action"
                            name={`copy-cta-${campaign.uuid}`}
                            value={form.form.data.call_to_action}
                            onChange={(value) => form.setField('call_to_action', value)}
                            onBlur={() => form.touch('call_to_action')}
                            error={form.errors.call_to_action}
                            hint="The Meta CTA code, e.g. GET_QUOTE."
                            required
                            maxLength={100}
                        />
                    </div>
                    <TextareaField
                        label="Primary text"
                        name={`copy-primary-${campaign.uuid}`}
                        value={form.form.data.primary_text}
                        onChange={(value) => form.setField('primary_text', value)}
                        onBlur={() => form.touch('primary_text')}
                        error={form.errors.primary_text}
                        rows={4}
                        maxLength={5000}
                        required
                    />
                    <TextareaField
                        label="Description"
                        name={`copy-description-${campaign.uuid}`}
                        value={form.form.data.description}
                        onChange={(value) => form.setField('description', value)}
                        onBlur={() => form.touch('description')}
                        error={form.errors.description}
                        rows={2}
                        maxLength={500}
                    />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <TagsField
                            label="Hashtags"
                            name={`copy-hashtags-${campaign.uuid}`}
                            value={form.form.data.hashtags}
                            onChange={(value) => form.setField('hashtags', value)}
                            onBlur={() => form.touch('hashtags')}
                            error={form.errors.hashtags}
                            hint="Up to 20; press Enter or comma to add."
                            maxTags={20}
                        />
                        <TagsField
                            label="Lead-form questions"
                            name={`copy-questions-${campaign.uuid}`}
                            value={form.form.data.lead_form_questions}
                            onChange={(value) => form.setField('lead_form_questions', value)}
                            onBlur={() => form.touch('lead_form_questions')}
                            error={form.errors.lead_form_questions}
                            hint="Only used by a lead-form campaign."
                            maxTags={10}
                        />
                    </div>

                    {error !== null ? (
                        <p role="alert" className="text-sm font-medium text-aq-danger-strong">
                            {error}
                        </p>
                    ) : null}

                    <div className="flex justify-end">
                        <AppButton type="submit" loading={pending} disabled={!form.form.isDirty}>
                            Save ad copy
                        </AppButton>
                    </div>
                </form>
            </CardContent>

            <CrudDialog
                open={confirmSave}
                onOpenChange={setConfirmSave}
                title="Save copy changes?"
                description="This is a new script revision. Both approvals are revoked and the campaign returns to review."
                confirmLabel="Save copy changes"
                onConfirm={save}
                loading={pending}
                error={error}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The approved script is v{campaign.scriptVersion}.
                    {returnsToDraft
                        ? ' Saving a published or scheduled campaign returns it to draft.'
                        : ' You will need to approve the script and storyboard again.'}
                </p>
            </CrudDialog>
        </Card>
    );
}
