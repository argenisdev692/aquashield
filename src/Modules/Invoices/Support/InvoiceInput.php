<?php

declare(strict_types=1);

namespace Modules\Invoices\Support;

/**
 * What a create or an update asks to write, typed once at the edge. A field the
 * request left out keeps its value; a field it blanked is cleared: `header` holds
 * only the fields that were sent, and a null amount or `lines` is "not sent".
 */
final readonly class InvoiceInput
{
    /** @var list<string> */
    public const array HEADER_FIELDS = [
        'invoice_date', 'bill_to_name', 'bill_to_address', 'bill_to_phone', 'bill_to_email',
        'date_received', 'date_inspected', 'date_entered', 'price_list_code', 'notes',
    ];

    /**
     * @param array<string, string|null> $header the header fields that were sent; a blank is null
     * @param list<InvoiceLineInput>|null $lines null when the request left them out
     */
    public function __construct(
        public array $header,
        public ?string $overheadPercent,
        public ?string $profitPercent,
        public ?string $taxPercent,
        public ?string $amountPaid,
        public ?array $lines,
    ) {}

    /**
     * The one place the validated request is read as untyped data.
     *
     * @param array<string, mixed> $validated validated by `InvoiceValidation`
     */
    public static function fromValidated(array $validated): self
    {
        $header = [];

        foreach (self::HEADER_FIELDS as $field) {
            if (array_key_exists($field, $validated)) {
                $header[$field] = self::filled($validated[$field]);
            }
        }

        $items = $validated['items'] ?? null;

        return new self(
            header: $header,
            overheadPercent: self::number($validated['overhead_percent'] ?? null),
            profitPercent: self::number($validated['profit_percent'] ?? null),
            taxPercent: self::number($validated['tax_percent'] ?? null),
            amountPaid: self::number($validated['amount_paid'] ?? null),
            lines: is_array($items) ? array_map(self::line(...), array_values($items)) : null,
        );
    }

    /**
     * Values for the header fields the request did not send. A blank one is none.
     *
     * @param array<string, string|null> $defaults
     */
    public function withHeaderDefaults(array $defaults): self
    {
        return new self(
            [...array_map(self::filled(...), $defaults), ...$this->header],
            $this->overheadPercent,
            $this->profitPercent,
            $this->taxPercent,
            $this->amountPaid,
            $this->lines,
        );
    }

    /**
     * The lines to use when the request sent none.
     *
     * @param list<InvoiceLineInput> $lines
     */
    public function withLines(array $lines): self
    {
        return new self($this->header, $this->overheadPercent, $this->profitPercent, $this->taxPercent, $this->amountPaid, $this->lines ?? $lines);
    }

    private static function line(mixed $item): InvoiceLineInput
    {
        $line = is_array($item) ? $item : [];

        return new InvoiceLineInput(
            serviceDate: self::filled($line['service_date'] ?? null),
            serviceName: self::number($line['service_name'] ?? null) ?? '',
            description: is_string($line['description'] ?? null) ? $line['description'] : null,
            unit: self::number($line['unit'] ?? null) ?? '',
            quantity: self::number($line['quantity'] ?? null) ?? '0',
            rate: self::number($line['rate'] ?? null) ?? '0',
            taxable: (bool) ($line['taxable'] ?? false),
        );
    }

    private static function filled(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** A validated numeric (or text) input as text: JSON sends 10 and "10" alike. */
    private static function number(mixed $value): ?string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : null;
    }
}
