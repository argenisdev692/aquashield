/**
 * The solid icons of the claim screens. Lucide draws outlines, so each glyph
 * says how it fills: a detail inside the shape is cut out in the card colour.
 */
import { Camera, Droplet, FileText, Home, ShieldCheck, UserRound, Users, Zap } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ICON_INK, ICON_STROKE } from '../definitions';

/** The first path is the shape; the ones after it are drawn over the fill. */
const CUT_OUT = 'fill-current [&>path+path]:stroke-aq-card';

const FILLS = new Map<LucideIcon, string>([
    [Camera, 'fill-current [&>circle]:fill-aq-card'],
    [Droplet, 'fill-current'],
    [FileText, CUT_OUT],
    [Home, 'fill-current'],
    [ShieldCheck, CUT_OUT],
    [UserRound, 'fill-current'],
    [Users, 'fill-current'],
    [Zap, 'fill-current'],
]);

/** An icon with no entry stays an outline. Decorative: the text beside it names it. */
export default function ClaimIcon({
    icon: Icon,
    className,
}: {
    icon: LucideIcon;
    className?: string;
}) {
    return (
        <Icon
            className={cn(ICON_INK, FILLS.get(Icon), className)}
            strokeWidth={ICON_STROKE}
            aria-hidden="true"
        />
    );
}
