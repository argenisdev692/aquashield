/** The card beside the wizard: what the claim holds so far. */
import { Droplet, FileText, Home, UserRound } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { Card, CardContent } from '@/Components/ui/card';
import { Tag } from '@/Components/ui/tag';
import ClaimIcon from './ClaimIcon';

interface ClaimOverviewProps {
    number: string;
    status: string;
    damageType: string;
    customer: string;
    property: string;
}

function Fact({ icon, label, value }: { icon: LucideIcon; label: string; value: string }) {
    return (
        <div className="relative ps-8">
            <dt className="text-xs text-surface-600 dark:text-surface-300">
                <ClaimIcon icon={icon} className="absolute start-0 top-0.5 size-5" />
                {label}
            </dt>
            <dd className="text-sm font-semibold wrap-anywhere text-surface-900 dark:text-surface-0">
                {value === '' ? 'Not set yet' : value}
            </dd>
        </div>
    );
}

export default function ClaimOverview({
    number,
    status,
    damageType,
    customer,
    property,
}: ClaimOverviewProps) {
    return (
        <aside aria-label="Claim overview" className="lg:sticky lg:top-20">
            {/* The image closes the card flush; without it the padding stays. */}
            <Card className="overflow-hidden lg:pb-0 lg:dark:pb-(--card-spacing)">
                <CardContent className="flex flex-col gap-4">
                    <h2 className="flex items-center gap-2 text-lg font-bold text-surface-900 dark:text-surface-0">
                        <ClaimIcon icon={FileText} className="size-6" />
                        Claim overview
                    </h2>
                    <div>
                        <p className="text-xs text-surface-600 dark:text-surface-300">
                            Claim number
                        </p>
                        <p className="text-xl font-bold wrap-anywhere text-surface-900 dark:text-surface-0">
                            {number === '' ? 'Assigned on submit' : number}
                        </p>
                    </div>
                    <div>
                        <p className="mb-1 text-xs text-surface-600 dark:text-surface-300">
                            Status
                        </p>
                        <Tag
                            variant="warning"
                            className="px-4 py-1 text-sm tracking-normal normal-case"
                        >
                            {status === '' ? 'Drafting' : status}
                        </Tag>
                    </div>
                    <dl className="flex flex-col gap-3 border-t border-aq-content-line pt-4">
                        <Fact icon={Droplet} label="Damage type" value={damageType} />
                        <Fact icon={UserRound} label="Customer" value={customer} />
                        <Fact icon={Home} label="Property" value={property} />
                    </dl>
                </CardContent>
                <img
                    src="/img/house.webp"
                    alt=""
                    width={480}
                    height={300}
                    decoding="async"
                    className="hidden w-full lg:block lg:dark:hidden"
                />
            </Card>
        </aside>
    );
}
