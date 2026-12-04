/**
 * Leads still in the `new` stage, for the header bell. The key sits under the
 * module prefix, so any lead write that invalidates it refreshes the bell.
 */
import { useHeaderFeed } from '@/Modules/Shell/hooks/useHeaderFeed';
import { LEAD_APPOINTMENT_QUERY_PREFIX } from './useLeadAppointmentInvalidator';

export function useNewLeads() {
    return useHeaderFeed<Modules.LeadAppointment.Application.Dtos.NewLeadPreviewData>({
        key: [...LEAD_APPOINTMENT_QUERY_PREFIX, 'new-leads'],
        url: '/leads/new-summary',
        permission: 'VIEW_ANY_LEAD',
    });
}
