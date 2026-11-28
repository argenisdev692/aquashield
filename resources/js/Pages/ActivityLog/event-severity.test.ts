import { describe, expect, it } from 'vitest';
import { eventSeverity } from './event-severity';

describe('activity event severity', () => {
    it('marks failures and refusals as destructive, even when the event mentions backup', () => {
        expect(eventSeverity('backup.failed')).toBe('destructive');
        expect(eventSeverity('backup.delete_refused')).toBe('destructive');
        expect(eventSeverity('backup.restore_conflict')).toBe('destructive');
        expect(eventSeverity('auth.failed')).toBe('destructive');
    });

    it('marks quarantine, purge, deletion and a skipped run as warnings', () => {
        expect(eventSeverity('backup.quarantined')).toBe('warning');
        expect(eventSeverity('backup.purged')).toBe('warning');
        expect(eventSeverity('backup.skipped')).toBe('warning');
        expect(eventSeverity('role.deleted')).toBe('warning');
    });

    it('marks completed, restored and created events as success', () => {
        expect(eventSeverity('backup.completed')).toBe('success');
        expect(eventSeverity('backup.restored')).toBe('success');
        expect(eventSeverity('user.created')).toBe('success');
    });

    it('leaves neutral lifecycle events on the default variant', () => {
        expect(eventSeverity('backup.started')).toBe('default');
        expect(eventSeverity('backup.run_requested')).toBe('default');
        expect(eventSeverity('role.updated')).toBe('default');
    });
});
