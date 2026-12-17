// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useState } from 'react';
import type { AddressSelection, AddressSuggestion } from '@/lib/google-maps';

const { createAutocompleteSessionToken, fetchAddressSuggestions, toAddressSelection } = vi.hoisted(
    () => ({
        createAutocompleteSessionToken: vi.fn<() => Promise<unknown>>(),
        fetchAddressSuggestions: vi.fn<(...args: unknown[]) => Promise<AddressSuggestion[]>>(),
        toAddressSelection: vi.fn<(suggestion: AddressSuggestion) => Promise<AddressSelection>>(),
    }),
);

vi.mock('@/lib/client-log', () => ({ reportClientError: vi.fn<() => void>() }));

vi.mock('@/lib/google-maps', async (importOriginal) => {
    const actual = await importOriginal<typeof import('@/lib/google-maps')>();

    return {
        ...actual,
        createAutocompleteSessionToken,
        fetchAddressSuggestions,
        toAddressSelection,
    };
});

import { reportClientError } from '@/lib/client-log';
import { PlacesConfigurationError } from '@/lib/google-maps';
import AddressAutocompleteField from './AddressAutocompleteField';

const suggestion = {
    id: 'place-1',
    main_text: '123 Main St',
    secondary_text: 'Dallas, TX',
    prediction: {} as google.maps.places.PlacePrediction,
} satisfies AddressSuggestion;

const selection: AddressSelection = {
    address: '123 Main St',
    formatted_address: '123 Main St, Dallas, TX 75201',
    zip_code: '75201',
    city: 'Dallas',
    state: 'TX',
    country: 'United States',
    latitude: 32.7767,
    longitude: -96.797,
};

function Harness({ onAddressSelect }: { onAddressSelect: (value: AddressSelection) => void }) {
    const [value, setValue] = useState('');

    return (
        <AddressAutocompleteField
            label="Street address"
            name="address"
            value={value}
            onChange={setValue}
            onAddressSelect={onAddressSelect}
            apiKey="test-key"
        />
    );
}

beforeEach(() => {
    createAutocompleteSessionToken.mockReset().mockResolvedValue({});
    fetchAddressSuggestions.mockReset().mockResolvedValue([suggestion]);
    toAddressSelection.mockReset();
});

afterEach(cleanup);

describe('AddressAutocompleteField selection races', () => {
    it('ignores a Place Details result after the user has typed a newer address', async () => {
        let resolveSelection: ((value: AddressSelection) => void) | undefined;
        toAddressSelection.mockImplementationOnce(
            () =>
                new Promise<AddressSelection>((resolve) => {
                    resolveSelection = resolve;
                }),
        );
        const onAddressSelect = vi.fn<(value: AddressSelection) => void>();

        render(<Harness onAddressSelect={onAddressSelect} />);

        const input = screen.getByRole('combobox', { name: 'Street address' });
        act(() => input.focus());
        fireEvent.change(input, { target: { value: '123 Main' } });
        fireEvent.click(await screen.findByRole('option', { name: /123 Main St/ }));
        fireEvent.change(input, { target: { value: '456 New St' } });

        await act(async () => {
            resolveSelection?.(selection);
            await Promise.resolve();
        });

        expect((input as HTMLInputElement).value).toBe('456 New St');
        expect(onAddressSelect).not.toHaveBeenCalled();
    });
});

const typeAddress = (value: string): HTMLInputElement => {
    const input = screen.getByRole<HTMLInputElement>('combobox', { name: 'Street address' });
    act(() => input.focus());
    fireEvent.change(input, { target: { value } });

    return input;
};

describe('AddressAutocompleteField errors and announcements', () => {
    it('never shows the SDK message, and reports the failure', async () => {
        fetchAddressSuggestions.mockRejectedValue(new Error('PERMISSION_DENIED: key AIza-secret'));
        render(<Harness onAddressSelect={() => undefined} />);
        typeAddress('123 Main');

        const alert = await screen.findByRole('alert');
        expect(alert.textContent).toBe(
            'Address search is unavailable right now. Type the address manually or try again.',
        );
        expect(reportClientError).toHaveBeenCalledWith(
            'network',
            expect.any(Error),
            'address lookup',
        );
    });

    it('keeps its own explanation when the map key is missing', async () => {
        fetchAddressSuggestions.mockRejectedValue(new PlacesConfigurationError('No key here.'));
        render(<Harness onAddressSelect={() => undefined} />);
        typeAddress('123 Main');

        expect((await screen.findByRole('alert')).textContent).toBe('No key here.');
    });

    it('puts only options in the listbox and announces how many there are', async () => {
        render(<Harness onAddressSelect={() => undefined} />);
        const input = typeAddress('123 Main');
        const listbox = await screen.findByRole('listbox');

        expect(Array.from(listbox.children).map((child) => child.getAttribute('role'))).toEqual([
            'option',
        ]);
        expect(input.getAttribute('aria-controls')).toBe(listbox.id);
        expect(screen.getByRole('status').textContent).toBe('1 address suggestion available.');
    });

    it('does not pick a hidden suggestion while a newer search is pending', async () => {
        render(<Harness onAddressSelect={() => undefined} />);
        const input = typeAddress('123 Main');
        await screen.findByRole('listbox');

        fireEvent.change(input, { target: { value: '123 Main St' } });
        fireEvent.keyDown(input, { key: 'ArrowDown' });
        fireEvent.keyDown(input, { key: 'Enter' });

        expect(toAddressSelection).not.toHaveBeenCalled();
        expect(input.getAttribute('aria-activedescendant')).toBeNull();
    });

    it('has no listbox, and says so, when nothing matches', async () => {
        fetchAddressSuggestions.mockResolvedValue([]);
        render(<Harness onAddressSelect={() => undefined} />);
        const input = typeAddress('123 Main');

        await screen.findByText(/No US addresses found\. Keep typing/);
        expect(screen.queryByRole('listbox')).toBeNull();
        expect(input.getAttribute('aria-expanded')).toBe('false');
        expect(screen.getByRole('status').textContent).toBe('No US addresses found.');
    });
});

describe('AddressAutocompleteField pending lookup', () => {
    const pendingLookup = (): { resolve: () => Promise<void> } => {
        let settle: ((value: AddressSelection) => void) | undefined;
        toAddressSelection.mockImplementationOnce(
            () =>
                new Promise<AddressSelection>((resolve) => {
                    settle = resolve;
                }),
        );

        return {
            resolve: () =>
                act(async () => {
                    settle?.(selection);
                    await Promise.resolve();
                }),
        };
    };

    function Watched({
        disabled = false,
        onLookupChange,
        onAddressSelect,
    }: {
        disabled?: boolean;
        onLookupChange: (pending: boolean) => void;
        onAddressSelect: (value: AddressSelection) => void;
    }) {
        const [value, setValue] = useState('');

        return (
            <AddressAutocompleteField
                label="Street address"
                name="address"
                value={value}
                onChange={setValue}
                onAddressSelect={onAddressSelect}
                onLookupChange={onLookupChange}
                disabled={disabled}
                apiKey="test-key"
            />
        );
    }

    const pick = async (): Promise<void> => {
        typeAddress('123 Main');
        fireEvent.click(await screen.findByRole('option', { name: /123 Main St/ }));
    };

    it('says while a picked address is still being looked up', async () => {
        const lookup = pendingLookup();
        const onLookupChange = vi.fn<(pending: boolean) => void>();
        render(<Watched onLookupChange={onLookupChange} onAddressSelect={() => undefined} />);
        await pick();

        expect(onLookupChange).toHaveBeenLastCalledWith(true);
        await lookup.resolve();
        expect(onLookupChange).toHaveBeenLastCalledWith(false);
    });

    it('stops waiting once the address is typed over', async () => {
        pendingLookup();
        const onLookupChange = vi.fn<(pending: boolean) => void>();
        render(<Watched onLookupChange={onLookupChange} onAddressSelect={() => undefined} />);
        await pick();
        typeAddress('456 New St');

        expect(onLookupChange).toHaveBeenLastCalledWith(false);
    });

    it('discards a result that lands after the field was locked', async () => {
        const lookup = pendingLookup();
        const onLookupChange = vi.fn<(pending: boolean) => void>();
        const onAddressSelect = vi.fn<(value: AddressSelection) => void>();
        const rendered = render(
            <Watched onLookupChange={onLookupChange} onAddressSelect={onAddressSelect} />,
        );
        await pick();

        rendered.rerender(
            <Watched disabled onLookupChange={onLookupChange} onAddressSelect={onAddressSelect} />,
        );
        await lookup.resolve();

        expect(onAddressSelect).not.toHaveBeenCalled();
        expect(onLookupChange).toHaveBeenLastCalledWith(false);
    });
});
