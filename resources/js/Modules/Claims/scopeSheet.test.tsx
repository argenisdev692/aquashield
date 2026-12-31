// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { a11yViolations } from '@/test/a11y';
import { submitted } from '@/test/inertiaDouble';
import ScopeSheet, { type ScopeSheetProps } from './components/ScopeSheet';

vi.mock('@inertiajs/react', () => import('@/test/inertiaDouble'));

beforeAll(() => {
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe(): void {}
            unobserve(): void {}
            disconnect(): void {}
        },
    );
    Element.prototype.scrollIntoView = () => undefined;
});

afterEach(() => {
    cleanup();
    vi.clearAllMocks();
});

const PAGE: ScopeSheetProps['page'] = {
    claim_uuid: '01990000-0000-7000-8000-000000000001',
    claim_reference: 'AQ-000123',
    claimant_name: 'Maria Lopez',
    address: '12 Bay Street, Houston, TX 77001',
    max_front_house_photos: 3,
    max_house_number_photos: 1,
    max_zones: 20,
    max_zone_photos: 12,
    max_total_zone_photos: 120,
    max_upload_batch: 10,
};

const SHEET: NonNullable<ScopeSheetProps['sheet']> = {
    uuid: '01990000-0000-7000-8000-000000000002',
    description: null,
    created_by: 'Ana Perez',
    updated_at: '2026-12-18T10:00:00+00:00',
    front_house_photos: [{ uuid: 'p1', url: '/front.webp' }],
    house_number_photos: [],
    zones: [
        {
            uuid: 'z1',
            zone_name: 'Kitchen',
            position: 1,
            notes: 'Stained ceiling',
            photos: [{ uuid: 'z1p1', url: '/kitchen.webp' }],
        },
    ],
    registered_at: null,
    pdf_current: false,
};

const BASE = `/claims/${PAGE.claim_uuid}/scope-sheet`;

const show = (props: Partial<ScopeSheetProps> = {}) =>
    render(
        <ScopeSheet
            page={PAGE}
            sheet={SHEET}
            zoneOptions={[{ value: 'zone-a', label: 'Bathroom' }]}
            canCreate
            canUpdate
            canDelete
            {...props}
        />,
    );

describe('scope sheet screen', () => {
    it('starts a sheet for a claim that has none', () => {
        show({ sheet: null });

        fireEvent.click(screen.getByRole('button', { name: /start scope sheet/i }));

        expect(submitted).toHaveBeenCalledWith(BASE, { description: '' }, expect.anything());
    });

    it('offers no start to someone who may not create one', () => {
        show({ sheet: null, canCreate: false });

        expect(screen.queryByRole('button', { name: /start scope sheet/i })).toBeNull();
        expect(screen.getByRole('heading', { name: 'No scope sheet yet' })).toBeTruthy();
    });

    it('uploads chosen photos to their album', async () => {
        show();
        const file = new File(['x'], 'front.jpg', { type: 'image/jpeg' });

        fireEvent.change(screen.getByLabelText(/add front of the house photos/i), {
            target: { files: [file] },
        });

        await waitFor(() =>
            expect(submitted).toHaveBeenCalledWith(
                `${BASE}/presentation-photos/front_house`,
                { photos: [file] },
                expect.objectContaining({ forceFormData: true }),
            ),
        );
    });

    it('registers from the review step and offers the PDF only once there is one', () => {
        const view = show();

        fireEvent.click(screen.getByRole('button', { name: /review & register/i }));
        expect(screen.queryByRole('button', { name: /download pdf/i })).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Register scope sheet' }));

        expect(submitted).toHaveBeenCalledWith(`${BASE}/document`, {}, expect.anything());

        view.unmount();
        show({ sheet: { ...SHEET, registered_at: '2026-12-18T11:00:00+00:00' } });
        expect(screen.getByText('Changes not in the PDF')).toBeTruthy();
        expect(screen.getAllByRole('button', { name: /download pdf/i }).length).toBeGreaterThan(0);
    });

    it('will not register a sheet without an affected area', () => {
        show({ sheet: { ...SHEET, zones: [] } });

        fireEvent.click(screen.getByRole('button', { name: 'Continue' }));
        fireEvent.click(screen.getByRole('button', { name: 'Continue' }));

        expect(screen.getByRole('button', { name: 'Register scope sheet' })).toHaveProperty(
            'disabled',
            true,
        );
    });

    it('saves a new order of the areas from the move buttons', () => {
        const [kitchen] = SHEET.zones;
        const bathroom = {
            ...kitchen!,
            uuid: 'z2',
            zone_name: 'Bathroom',
            position: 2,
            photos: [],
        };
        show({ sheet: { ...SHEET, zones: [kitchen!, bathroom] } });
        fireEvent.click(screen.getByRole('button', { name: 'Continue' }));

        expect(screen.getByRole('button', { name: 'Reorder Kitchen, area 1' })).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Move Bathroom, area 2 up' }));

        expect(submitted).toHaveBeenCalledWith(
            `${BASE}/zones/order`,
            { uuids: ['z2', 'z1'] },
            expect.anything(),
        );
    });

    it('asks before removing a photo', () => {
        show();

        fireEvent.click(screen.getByRole('button', { name: 'Remove Front of the house photo 1' }));
        expect(submitted).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Remove' }));

        expect(submitted).toHaveBeenCalledWith(
            `${BASE}/presentation-photos/front_house/p1`,
            undefined,
            expect.anything(),
        );
    });

    it('shows the photos without any control to someone who may not change them', () => {
        show({ canUpdate: false, canDelete: false });

        expect(screen.getByRole('img', { name: 'Front of the house 1' })).toBeTruthy();
        expect(screen.queryByLabelText(/add front of the house photos/i)).toBeNull();
        expect(screen.queryByRole('button', { name: /remove/i })).toBeNull();
    });

    it('has no accessibility violations', async () => {
        const view = show();

        expect(await a11yViolations(view.container)).toEqual([]);
    });

    it('opens a photo large without writing anything', async () => {
        show();

        fireEvent.click(screen.getByRole('button', { name: 'View Front of the house photo 1' }));

        await screen.findByRole('dialog');
        expect(document.querySelector('[data-lightbox-stage] img')?.getAttribute('src')).toBe(
            '/front.webp',
        );
        expect(submitted).not.toHaveBeenCalled();
    });

    it('lets someone who may not change the sheet view its photos large', async () => {
        show({ canUpdate: false });

        fireEvent.click(screen.getByRole('button', { name: 'View Front of the house photo 1' }));

        expect((await screen.findByRole('dialog')).textContent).toContain('Image 1 of 1');
    });
});
