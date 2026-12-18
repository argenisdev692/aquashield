/**
 * Leads still in the `new` stage, for the header bell. The key sits under the
 * module prefix, so any lead write that invalidates it refreshes the bell.
 */
import { useHeaderFeed } from '@/Modules/Shell/hooks/useHeaderFeed';
import { LEAD_APPOINTMENT_QUERY_PREFIX } from './useLeadAppointmentInvalidator';

type NewLeadPreview = Modules.LeadAppointment.Application.Dtos.NewLeadPreviewData;

const isNewLeadPreview = (value: unknown): value is NewLeadPreview =>
    typeof value === 'object' &&
    value !== null &&
    'uuid' in value &&
    typeof value.uuid === 'string' &&
    'full_name' in value &&
    typeof value.full_name === 'string' &&
    'created_at' in value &&
    (value.created_at === null || typeof value.created_at === 'string');

export function useNewLeads() {
    return useHeaderFeed({
        isItem: isNewLeadPreview,
        key: [...LEAD_APPOINTMENT_QUERY_PREFIX, 'new-leads'],
        url: '/leads/new-summary',
        permission: 'VIEW_ANY_LEAD',
    });
}
