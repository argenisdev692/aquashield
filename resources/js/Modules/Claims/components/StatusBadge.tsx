/** A claim status in its own catalogue colour, or neutral when it has none. */
import { Tag } from '@/Components/ui/tag';
import ColorBadge from '@/Components/ColorBadge';

export default function StatusBadge({ label, color }: { label: string; color: string | null }) {
    return color === null || color === '' ? (
        <Tag className="tracking-normal normal-case">{label}</Tag>
    ) : (
        <ColorBadge color={color}>{label}</ColorBadge>
    );
}
