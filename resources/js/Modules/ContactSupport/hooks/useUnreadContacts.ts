/** Unread contact messages, for the sidebar badge and the header menu. */
import { useQueryClient } from '@tanstack/react-query';
import { useHeaderFeed } from '@/Modules/Shell/hooks/useHeaderFeed';

const UNREAD_CONTACTS_KEY = ['contact-support', 'unread'] as const;

export function useUnreadContacts() {
    return useHeaderFeed<Modules.ContactSupport.Data.ContactSupportPreviewData>({
        key: UNREAD_CONTACTS_KEY,
        url: '/contact-supports/unread',
        permission: 'VIEW_ANY_CONTACT_SUPPORT',
    });
}

/** For a screen that has just changed which messages are unread. */
export function useRefreshUnreadContacts(): () => void {
    const queryClient = useQueryClient();

    return () => void queryClient.invalidateQueries({ queryKey: UNREAD_CONTACTS_KEY });
}
