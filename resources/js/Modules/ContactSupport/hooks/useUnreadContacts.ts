/** Unread contact messages, for the sidebar badge and the header menu. */
import { useQueryClient } from '@tanstack/react-query';
import { useHeaderFeed } from '@/Modules/Shell/hooks/useHeaderFeed';

const UNREAD_CONTACTS_KEY = ['contact-support', 'unread'] as const;

type ContactPreview = Modules.ContactSupport.Data.ContactSupportPreviewData;

const isContactPreview = (value: unknown): value is ContactPreview =>
    typeof value === 'object' &&
    value !== null &&
    'uuid' in value &&
    typeof value.uuid === 'string' &&
    'full_name' in value &&
    typeof value.full_name === 'string' &&
    'subject' in value &&
    typeof value.subject === 'string' &&
    'created_at' in value &&
    (value.created_at === null || typeof value.created_at === 'string');

export function useUnreadContacts() {
    return useHeaderFeed({
        isItem: isContactPreview,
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
