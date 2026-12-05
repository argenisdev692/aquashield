import NotSet from '@/Components/NotSet';

/** One `Intl` instance for every cell. */
const USD = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

/**
 * The wire value is a decimal string with two places. `decimal(10,2)` has ten
 * significant digits, which a double formats exactly; it is never sent back.
 */
export default function Price({ value }: { value: string | null }) {
    return value === null || value === '' ? <NotSet /> : <>{USD.format(Number(value))}</>;
}
