/**
 * The two header menus: new leads (bell) and unread contact messages (inbox).
 * An account without the list permission does not get the icon at all.
 */
import { usePage } from '@inertiajs/react';
import HeaderInbox, { type InboxItem } from '@/Components/HeaderInbox';
import { formatDateTime } from '@/lib/date';
import { useUnreadContacts } from '@/Modules/ContactSupport/hooks/useUnreadContacts';
import { useNewLeads } from '@/Modules/LeadAppointment/hooks/useNewLeads';

export default function HeaderFeeds() {
    const page = usePage<{ authPermissions?: string[] }>();
    const can = (permission: string): boolean =>
        (page.props.authPermissions ?? []).includes(permission);

    const leads = useNewLeads();
    const contacts = useUnreadContacts();

    const leadItems: InboxItem[] = leads.latest.map((lead) => ({
        id: lead.uuid,
        title: lead.full_name,
        time: formatDateTime(lead.created_at),
        href: can('VIEW_LEAD') ? `/leads/${lead.uuid}` : undefined,
        unread: true,
    }));

    const contactItems: InboxItem[] = contacts.latest.map((contact) => ({
        id: contact.uuid,
        title: contact.full_name,
        body: contact.subject,
        time: formatDateTime(contact.created_at),
        href: can('VIEW_CONTACT_SUPPORT') ? `/contact-supports/${contact.uuid}` : undefined,
        unread: true,
    }));

    return (
        <>
            {leads.allowed && (
                <HeaderInbox
                    kind="leads"
                    items={leadItems}
                    count={leads.count}
                    footer={{
                        label: 'View all new leads',
                        href: '/leads?filter[status]=new&filter[spam]=ham',
                    }}
                />
            )}
            {contacts.allowed && (
                <HeaderInbox
                    kind="contacts"
                    items={contactItems}
                    count={contacts.count}
                    footer={{ label: 'Open the contact inbox', href: '/contact-supports' }}
                />
            )}
        </>
    );
}
