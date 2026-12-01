import { router } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import { useEffect, useEffectEvent, useState } from 'react';
import CrudDialog from '@/Components/DataTable/CrudDialog';
import { AppButton, DateTimeField, FormErrorSummary } from '@/Components/Forms';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card';
import { formatDateTime } from '@/lib/date';
import { httpErrorCopy, NETWORK_ERROR_COPY } from '@/lib/inertia-errors';
import { useUnsavedChangesWarning, useZodForm } from '@/lib/forms';
import {
    campaignCopyPayload,
    campaignScheduleSchema,
    toDateTimeLocal,
    toUtcIso,
} from '@/Modules/Campaigns/schemas/schedule';
import type { CampaignRow } from '@/Modules/Campaigns/types';

type CampaignScheduleCardProps = {
    campaign: CampaignRow;
    canEdit: boolean;
    canPublish: boolean;
    onDirtyChange?: (dirty: boolean) => void;
};

/**
 * Deferred publishing is still publishing: the due-publisher flips the row
 * without another human click. The schedule is a deliberate confirmation, and
 * the copy is sent unchanged so the handler does not mistake the save for a
 * script revision.
 */
export default function CampaignScheduleCard({
    campaign,
    canEdit,
    canPublish,
    onDirtyChange,
}: CampaignScheduleCardProps) {
    const [pending, setPending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [confirmSchedule, setConfirmSchedule] = useState(false);
    const [confirmCancel, setConfirmCancel] = useState(false);
    const [min, setMin] = useState('');
    const form = useZodForm({
        initial: { scheduled_at: toDateTimeLocal(campaign.scheduledAt) },
        schema: campaignScheduleSchema,
    });
    useUnsavedChangesWarning(form.form.isDirty);

    const reportDirty = useEffectEvent((dirty: boolean) => onDirtyChange?.(dirty));

    useEffect(() => {
        reportDirty(form.form.isDirty);

        return () => reportDirty(false);
    }, [form.form.isDirty]);

    useEffect(() => {
        setMin(toDateTimeLocal(new Date(Date.now() + 60_000).toISOString()));
    }, []);

    const isScheduled = campaign.status === 'scheduled';
    const canSchedule =
        canPublish &&
        (isScheduled || campaign.status === 'script_approved' || campaign.status === 'completed');
    const canCancel = isScheduled && canEdit;

    if (!canSchedule && !canCancel) {
        return null;
    }

    const copyReady = Boolean(
        campaign.headline !== null &&
        campaign.primaryText !== null &&
        campaign.callToAction !== null,
    );

    const handleError = (errors: Record<string, string>): void => {
        setError(
            errors.scheduled_at ??
                errors.approval ??
                errors.status ??
                Object.values(errors)[0] ??
                'The schedule could not be saved. Try again.',
        );
    };

    const saveSchedule = (): void => {
        const scheduledAt = toUtcIso(form.form.data.scheduled_at);

        if (scheduledAt === null) {
            setError('Choose a future date and time.');

            return;
        }

        setPending(true);
        setError(null);
        form.form.transform(() => ({
            ...campaignCopyPayload(campaign),
            status: 'scheduled',
            scheduled_at: scheduledAt,
        }));
        form.form.put(`/campaigns/${campaign.uuid}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.form.setDefaults();
                setConfirmSchedule(false);
            },
            onError: handleError,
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

    const cancelSchedule = (): void => {
        setPending(true);
        setError(null);

        router.put(
            `/campaigns/${campaign.uuid}`,
            { ...campaignCopyPayload(campaign), status: 'draft' },
            {
                preserveScroll: true,
                onSuccess: () => setConfirmCancel(false),
                onError: handleError,
                onHttpException: (response) => {
                    setError(httpErrorCopy(response.status));

                    return false;
                },
                onNetworkError: () => {
                    setError(NETWORK_ERROR_COPY);

                    return false;
                },
                onFinish: () => setPending(false),
            },
        );
    };

    const submit = (): void => {
        setError(null);
        form.submit(() => setConfirmSchedule(true));
    };

    return (
        <Card>
            <CardHeader className="gap-1">
                <CardTitle className="flex items-center gap-2 text-base">
                    <CalendarClock aria-hidden="true" className="size-4 text-aq-accent" />
                    Schedule
                </CardTitle>
                <CardDescription>
                    {isScheduled
                        ? `Scheduled for ${formatDateTime(campaign.scheduledAt)}. The due-publisher will publish it automatically.`
                        : 'Pick a future local time. The due-publisher publishes the approved revision without another click.'}
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-3">
                {canSchedule ? (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            submit();
                        }}
                        className="flex flex-col gap-3"
                    >
                        <FormErrorSummary
                            errors={form.errors}
                            submitAttempts={form.submitAttempts}
                        />
                        <DateTimeField
                            label="Publish at"
                            name={`schedule-${campaign.uuid}`}
                            value={form.form.data.scheduled_at}
                            onChange={(value) => form.setField('scheduled_at', value)}
                            onBlur={() => form.touch('scheduled_at')}
                            error={form.errors.scheduled_at}
                            hint="Local time. Converted to UTC when saved."
                            min={min}
                            required
                            disabled={pending || !copyReady}
                        />

                        {!copyReady ? (
                            <p role="alert" className="text-sm font-medium text-aq-danger-strong">
                                Complete the ad copy above before scheduling.
                            </p>
                        ) : null}

                        <div className="flex flex-wrap justify-end gap-2">
                            {canCancel ? (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    disabled={pending}
                                    onClick={() => {
                                        setError(null);
                                        setConfirmCancel(true);
                                    }}
                                >
                                    Cancel schedule
                                </Button>
                            ) : null}
                            <AppButton
                                type="submit"
                                loading={pending}
                                disabled={!copyReady || (isScheduled && !form.form.isDirty)}
                            >
                                {isScheduled ? 'Update schedule' : 'Schedule campaign'}
                            </AppButton>
                        </div>
                    </form>
                ) : (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm text-surface-600 dark:text-surface-300">
                            Scheduled for {formatDateTime(campaign.scheduledAt)}.
                        </p>
                        {canCancel ? (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={pending}
                                onClick={() => {
                                    setError(null);
                                    setConfirmCancel(true);
                                }}
                            >
                                Cancel schedule
                            </Button>
                        ) : null}
                    </div>
                )}

                {error !== null ? (
                    <p role="alert" className="text-sm font-medium text-aq-danger-strong">
                        {error}
                    </p>
                ) : null}
            </CardContent>

            <CrudDialog
                open={confirmSchedule}
                onOpenChange={setConfirmSchedule}
                title={isScheduled ? 'Update the schedule?' : 'Schedule this campaign?'}
                description="The due-publisher will publish the current revision at the selected time without another human click."
                confirmLabel={isScheduled ? 'Update schedule' : 'Schedule campaign'}
                onConfirm={saveSchedule}
                loading={pending}
                error={error}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    Publishes {formatDateTime(toUtcIso(form.form.data.scheduled_at))}. The schedule
                    uses the current approved copy; editing the copy afterwards returns the campaign
                    to review.
                </p>
            </CrudDialog>

            <CrudDialog
                open={confirmCancel}
                onOpenChange={setConfirmCancel}
                title="Cancel the schedule?"
                description="The campaign returns to draft and will not be published automatically."
                confirmLabel="Cancel schedule"
                confirmVariant="destructive"
                onConfirm={cancelSchedule}
                loading={pending}
                error={error}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    The approved copy is kept; you can schedule it again at any time.
                </p>
            </CrudDialog>
        </Card>
    );
}
