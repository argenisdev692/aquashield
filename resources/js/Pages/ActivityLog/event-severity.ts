/**
 * Event → tag severity for the audit trail.
 *
 * The match order is the rule: a failure/refusal is destructive even when the
 * event name also contains a broader word ("backup", "delete"). Quarantine,
 * purge and skip are warnings, not successes; "backup.*" alone is not a
 * success signal.
 */

export type EventSeverity = 'default' | 'destructive' | 'success' | 'warning';

export const eventSeverity = (event: string): EventSeverity => {
    const normalized = event.toLowerCase();

    if (/failed|error|exception|refused|conflict/.test(normalized)) {
        return 'destructive';
    }

    if (/skipped|quarantined|deleted|removed|purged/.test(normalized)) {
        return 'warning';
    }

    if (/completed|restored|created/.test(normalized)) {
        return 'success';
    }

    return 'default';
};
