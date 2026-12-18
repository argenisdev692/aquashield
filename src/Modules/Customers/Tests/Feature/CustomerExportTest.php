<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Customers\Models\Customer;
use Shared\Infrastructure\Export\ExportRows;

uses(RefreshDatabase::class);

/** @return Generator<int, array<string, string>> */
function customerExportPdfRows(int $count): Generator
{
    for ($i = 0; $i < $count; $i++) {
        yield ['first_name' => 'Ana'];
    }
}

it('keeps the set and order it started with while rows are added mid-export', function (): void {
    foreach (['Baker', 'Cole', 'Diaz', 'Ely'] as $name) {
        Customer::factory()->create(['last_name' => $name]);
    }

    $seen = [];

    foreach (ExportRows::inListOrder(Customer::query()->sortedBy('last_name'), 100, chunk: 2) as $customer) {
        $seen[] = $customer->last_name;

        if (count($seen) === 1) {
            // Sorts first: with offset paging it would push "Cole" onto the next page twice.
            Customer::factory()->create(['last_name' => 'Abbott']);
        }
    }

    expect($seen)->toBe(['Baker', 'Cole', 'Diaz', 'Ely']);
});

it('stops at the row limit', function (): void {
    Customer::factory()->count(3)->create();

    expect(iterator_to_array(ExportRows::inListOrder(Customer::query()->sortedBy('last_name'), 2), false))->toHaveCount(2);
});

it('splits a long PDF into short tables, each with its own header', function (string $view): void {
    $html = view($view, ['title' => 'Export', 'columns' => ['First name'], 'rows' => customerExportPdfRows(65)])->render();

    expect(substr_count($html, '<thead>'))->toBe(3)
        ->and(substr_count($html, '>Ana</td>'))->toBe(65);
})->with(['exports.customers', 'exports.properties']);

it('says so when a PDF has no rows', function (): void {
    $html = view('exports.customers', ['title' => 'Customers', 'columns' => ['First name'], 'rows' => customerExportPdfRows(0)])->render();

    expect($html)->toContain('No customers match the selected filters.')->not->toContain('<thead>');
});
