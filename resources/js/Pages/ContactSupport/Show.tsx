/** One contact message, read-only: the visitor's words stay as submitted. */
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Mail, MailOpen, RotateCcw, Trash2 } from 'lucide-react';
import { CrudDialog } from '@/Components/DataTable';
import AppButton from '@/Components/Forms/AppButton';
import { Button } from '@/Components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/date';
import { useContactSupportActions } from '@/Modules/ContactSupport/hooks/useContactSupportActions';

type Contact = Modules.ContactSupport.Data.ContactSupportDetailData;

type ContactSupportShowProps = {
    contact: Contact;
    canUpdate: boolean;
    canDelete: boolean;
    canRestore: boolean;
};

const statusOf = (contact: Contact) => {
    if (contact.deleted_at !== null) {
        return { label: 'Deleted', variant: 'destructive' } as const;
    }

    return contact.is_read
        ? ({ label: 'Read', variant: 'default' } as const)
        : ({ label: 'Unread', variant: 'warning' } as const);
};

const consentOf = (contact: Contact): string => {
    if (!contact.sms_consent) {
        return 'Not given';
    }

    const when = formatDateTime(contact.sms_consent_at);
    const evidence = [
        when && `on ${when}`,
        contact.sms_consent_source && `via ${contact.sms_consent_source}`,
        contact.consent_text_version && `text ${contact.consent_text_version}`,
    ].filter(Boolean);

    return ['Given', ...evidence].join(' · ');
};

export default function ContactSupportShow() {
    const { contact, canUpdate, canDelete, canRestore } = usePage<ContactSupportShowProps>().props;
    const actions = useContactSupportActions();
    const status = statusOf(contact);
    const ReadIcon = contact.is_read ? Mail : MailOpen;

    const details = [
        { label: 'Name', value: contact.full_name },
        { label: 'Email', value: contact.email },
        { label: 'Phone', value: contact.phone },
        { label: 'Received', value: formatDateTime(contact.created_at) || '—' },
        { label: 'SMS consent', value: consentOf(contact) },
        ...(contact.deleted_at !== null
            ? [{ label: 'Deleted', value: formatDateTime(contact.deleted_at) }]
            : []),
    ];

    return (
        <AppLayout
            title={contact.subject}
            subtitle={`From ${contact.full_name}`}
            actions={
                <>
                    <Button
                        variant="outline"
                        render={<Link href="/contact-supports" />}
                        nativeButton={false}
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Inbox
                    </Button>
                    {canUpdate && (
                        <AppButton
                            loading={actions.busy}
                            onClick={() => actions.markRead(contact.uuid, !contact.is_read)}
                        >
                            <ReadIcon className="size-4" aria-hidden="true" />
                            {contact.is_read ? 'Mark as unread' : 'Mark as read'}
                        </AppButton>
                    )}
                    {canRestore && (
                        <AppButton
                            loading={actions.busy}
                            onClick={() => actions.restore(contact.uuid)}
                        >
                            <RotateCcw className="size-4" aria-hidden="true" />
                            Restore
                        </AppButton>
                    )}
                    {canDelete && (
                        <Button variant="destructive" onClick={() => actions.askDelete(contact)}>
                            <Trash2 className="size-4" aria-hidden="true" />
                            Delete
                        </Button>
                    )}
                </>
            }
        >
            {/* No name or subject in the title: it ends up in browser history. */}
            <Head title="Message · Contact inbox" />

            {actions.actionError !== null && (
                <p
                    role="alert"
                    className="mb-4 rounded-lg border border-aq-danger/40 bg-aq-danger/5 px-3 py-2 text-sm text-aq-danger-strong"
                >
                    {actions.actionError}
                </p>
            )}

            <Card>
                <CardHeader>
                    <CardTitle className="flex flex-wrap items-center gap-2">
                        Message
                        <Tag variant={status.variant}>{status.label}</Tag>
                    </CardTitle>
                </CardHeader>
                <CardContent className="flex flex-col gap-6">
                    <p className="text-sm leading-relaxed wrap-break-word whitespace-pre-wrap">
                        {contact.message}
                    </p>
                    <dl className="grid gap-5 border-t border-aq-content-line pt-5 sm:grid-cols-2">
                        {details.map((detail) => (
                            <div key={detail.label} className="min-w-0">
                                <dt className="text-xs font-medium tracking-wide text-surface-500 dark:text-surface-300">
                                    {detail.label}
                                </dt>
                                <dd className="mt-1 text-sm wrap-break-word">{detail.value}</dd>
                            </div>
                        ))}
                    </dl>
                </CardContent>
            </Card>

            <CrudDialog
                open={actions.pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        actions.cancelDelete();
                    }
                }}
                title="Delete this message?"
                description="The message is soft-deleted and can be restored later."
                confirmLabel="Delete message"
                confirmVariant="destructive"
                loading={actions.deletePending}
                error={actions.deleteError}
                onConfirm={actions.confirmDelete}
            >
                <p className="text-sm text-surface-600 dark:text-surface-300">
                    From {contact.full_name}
                </p>
            </CrudDialog>
        </AppLayout>
    );
}
