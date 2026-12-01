/** Shared guards for the SocialMedia JSON endpoints. */
export const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null;

export const unwrapData = (payload: unknown): unknown => {
    if (!isRecord(payload) || !('data' in payload)) {
        throw new Error('The Social media service returned an unexpected payload.');
    }

    return payload.data;
};
