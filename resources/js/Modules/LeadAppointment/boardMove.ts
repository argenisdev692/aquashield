/**
 * The optimistic half of a stage change on the lead board.
 *
 * Pure on purpose: Inertia calls it with the current page props, applies the
 * result immediately and puts the original props back if the write fails
 * (a 422, a server error or an interrupted visit). The server stays the only
 * authority on what is legal; this only previews the move it is about to make.
 */
type LeadBoardColumn = Modules.LeadAppointment.Application.Dtos.LeadBoardColumnData;

/**
 * Move one card to another stage column and keep both column counts honest.
 *
 * The card goes to the top of the target column. The server decides the real
 * order, and its response replaces this preview. An unknown card, an unknown
 * stage or a move to the stage the card is already in returns the same array,
 * so Inertia has nothing to apply.
 */
export function moveLeadToStatus(
    columns: LeadBoardColumn[],
    uuid: string,
    status: string,
): LeadBoardColumn[] {
    const source = columns.find((column) => column.leads.some((lead) => lead.uuid === uuid));
    const target = columns.find((column) => column.status === status);
    const lead = source?.leads.find((candidate) => candidate.uuid === uuid);

    if (source === undefined || target === undefined || lead === undefined || source === target) {
        return columns;
    }

    return columns.map((column) => {
        if (column === source) {
            return {
                ...column,
                total: Math.max(0, column.total - 1),
                leads: column.leads.filter((candidate) => candidate.uuid !== uuid),
            };
        }

        if (column === target) {
            return {
                ...column,
                total: column.total + 1,
                leads: [{ ...lead, status }, ...column.leads],
            };
        }

        return column;
    });
}
