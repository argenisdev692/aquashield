<?php

declare(strict_types=1);

use Modules\Invoices\Support\InvoiceInput;
use Modules\Invoices\Support\InvoiceLineInput;

it('keeps a header field that was left out apart from one that was blanked', function (): void {
    $input = InvoiceInput::fromValidated(['bill_to_name' => 'Rosa', 'bill_to_phone' => '', 'unknown' => 'x', 'items' => []]);

    expect($input->header)->toBe(['bill_to_name' => 'Rosa', 'bill_to_phone' => null])
        ->and($input->lines)->toBe([]);
});

it('reads numbers of any JSON type as text, and leaves out what was not sent', function (): void {
    $input = InvoiceInput::fromValidated(['overhead_percent' => 10, 'tax_percent' => '7.5', 'amount_paid' => 12.5]);

    expect($input->overheadPercent)->toBe('10')
        ->and($input->taxPercent)->toBe('7.5')
        ->and($input->amountPaid)->toBe('12.5')
        ->and($input->profitPercent)->toBeNull()
        ->and($input->lines)->toBeNull();
});

it('reads a line, with a blank date or description as none', function (): void {
    $input = InvoiceInput::fromValidated(['items' => [
        ['service_date' => '', 'service_name' => 'Roof', 'description' => null, 'unit' => 'EA', 'quantity' => 1, 'rate' => '2.50', 'taxable' => true],
        ['service_date' => '2026-12-01', 'service_name' => 'Fence', 'unit' => 'LF', 'quantity' => '0', 'rate' => 3],
    ]]);

    expect($input->lines)->toEqual([
        new InvoiceLineInput(null, 'Roof', null, 'EA', '1', '2.50', true),
        new InvoiceLineInput('2026-12-01', 'Fence', null, 'LF', '0', '3', false),
    ]);
});

it('fills in only what the request left out', function (): void {
    $input = InvoiceInput::fromValidated(['bill_to_name' => 'Rosa', 'bill_to_email' => ''])
        ->withHeaderDefaults(['bill_to_name' => 'Customer', 'bill_to_email' => 'c@example.com', 'bill_to_phone' => '']);

    // The request's own values win, a blank one included; a blank default is none.
    expect($input->header)->toEqual(['bill_to_name' => 'Rosa', 'bill_to_email' => null, 'bill_to_phone' => null]);
});

it('takes the given lines only when the request sent none', function (): void {
    $line = new InvoiceLineInput(null, 'Roof', null, 'EA', '1', '2', false);
    $given = InvoiceInput::fromValidated([]);
    $sent = InvoiceInput::fromValidated(['items' => []]);

    expect($given->withLines([$line])->lines)->toBe([$line])
        ->and($sent->withLines([$line])->lines)->toBe([]);
});
