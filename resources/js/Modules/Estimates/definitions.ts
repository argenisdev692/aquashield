/** Copy, URLs and display rules the estimate screens share. No React, no network. */

export type Estimate = Modules.Estimates.Data.EstimateData;
export type EstimateDetail = Modules.Estimates.Data.EstimateDetailData;
export type EstimateStatus = Modules.Estimates.Enums.EstimateStatus;
export type EstimateType = Modules.Estimates.Enums.EstimateType;

export const estimateUrl = (uuid?: string, tail = ''): string =>
    uuid === undefined ? `/estimates${tail}` : `/estimates/${uuid}${tail}`;

export const STATUS_LABELS: Record<EstimateStatus, string> = {
    draft: 'Draft',
    sent: 'Sent',
    approved: 'Approved',
    rejected: 'Rejected',
};

export const TYPE_LABELS: Record<EstimateType, string> = {
    mitigation: 'Mitigation',
    reconstruction: 'Reconstruction',
};

export const STATUS_OPTIONS = Object.entries(STATUS_LABELS).map(([value, label]) => ({
    value,
    label,
}));

export const TYPE_OPTIONS = Object.entries(TYPE_LABELS).map(([value, label]) => ({
    value,
    label,
}));

export const isStatus = (value: string): value is EstimateStatus =>
    Object.hasOwn(STATUS_LABELS, value);

export const isType = (value: string): value is EstimateType => Object.hasOwn(TYPE_LABELS, value);

export const typeLabel = (value: string): string => (isType(value) ? TYPE_LABELS[value] : value);

export const isDraft = (estimate: Estimate): boolean =>
    estimate.status === 'draft' && estimate.deleted_at === null;

/** Nothing the other side was sent or agreed to is deleted. */
export const isDeletable = (estimate: Estimate): boolean =>
    (estimate.status === 'draft' || estimate.status === 'rejected') && estimate.deleted_at === null;

const USD = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

/** The wire value is a two-decimal string; it is only formatted, never sent back. */
export const money = (value: string): string => USD.format(Number(value));

export const moneyFromCents = (cents: number): string => USD.format(cents / 100);
