import { describe, expect, it } from 'vitest';
import { moveLeadToStatus } from './boardMove';

type Card = Modules.LeadAppointment.Application.Dtos.LeadCardData;
type Column = Modules.LeadAppointment.Application.Dtos.LeadBoardColumnData;

const card = (uuid: string, status: string): Card => ({
    uuid,
    full_name: `Lead ${uuid}`,
    phone: null,
    city: null,
    state: null,
    region: null,
    source: 'website',
    status,
    is_emergency: false,
    is_spam: false,
    last_contacted_at: null,
    inspection_at: null,
    created_at: null,
});

const board = (): Column[] => [
    { status: 'new', label: 'New', total: 7, leads: [card('a', 'new'), card('b', 'new')] },
    { status: 'contacted', label: 'Contacted', total: 1, leads: [card('c', 'contacted')] },
    { status: 'lost', label: 'Lost', total: 3, leads: [] },
];

describe('moveLeadToStatus', () => {
    it('moves the card to the top of the target column and adjusts both totals', () => {
        const next = moveLeadToStatus(board(), 'a', 'contacted');

        expect(next[0].leads.map((lead) => lead.uuid)).toEqual(['b']);
        expect(next[0].total).toBe(6);
        expect(next[1].leads.map((lead) => lead.uuid)).toEqual(['a', 'c']);
        expect(next[1].total).toBe(2);
        expect(next[1].leads[0].status).toBe('contacted');
    });

    it('counts the card in a column that shows none of its cards', () => {
        const next = moveLeadToStatus(board(), 'b', 'lost');

        expect(next[2].total).toBe(4);
        expect(next[2].leads.map((lead) => lead.uuid)).toEqual(['b']);
    });

    it('leaves the other columns and the input untouched', () => {
        const input = board();
        const snapshot = JSON.stringify(input);
        const next = moveLeadToStatus(input, 'a', 'contacted');

        expect(JSON.stringify(input)).toBe(snapshot);
        expect(next[2]).toBe(input[2]);
    });

    it('never lets a total go below zero', () => {
        const columns: Column[] = [
            { status: 'new', label: 'New', total: 0, leads: [card('a', 'new')] },
            { status: 'contacted', label: 'Contacted', total: 0, leads: [] },
        ];

        expect(moveLeadToStatus(columns, 'a', 'contacted')[0].total).toBe(0);
    });

    it.each([
        ['an unknown card', 'zzz', 'contacted'],
        ['an unknown stage', 'a', 'archived'],
        ['the stage the card is already in', 'a', 'new'],
    ])('returns the same array for %s', (_label, uuid, status) => {
        const input = board();

        expect(moveLeadToStatus(input, uuid, status)).toBe(input);
    });
});
