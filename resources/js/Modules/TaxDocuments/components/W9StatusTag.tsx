import { Tag } from '@/Components/ui/tag';
import { STATUS_LABEL, STATUS_VARIANT, type W9Status } from '../definitions';

/** The status in words; the colour only backs it up. */
export default function W9StatusTag({ status }: { status: W9Status }) {
    return <Tag variant={STATUS_VARIANT[status]}>{STATUS_LABEL[status]}</Tag>;
}
