{{--
    One invoice as the company's customer document, after the sample in `docs/INVOICE_MODULE`:
    letterhead, a tinted "Bill to" band, the lines, "Ways to pay" and the note to the customer
    beside the total, the payment and the balance. The bank details and the default note come from
    Company Data. It stands alone, not on `exports.pdf.layout`, which is the list report design.

    $invoice: Modules\Invoices\Data\InvoiceDetailData
    $contactEmail: ?string the collections mailbox, when there is one
--}}
@php
    $company = \Shared\Infrastructure\Company\CompanyProfile::pdfBranding();
    $profile = \Shared\Infrastructure\Company\CompanyProfile::data();
    $brand = \Shared\Infrastructure\Branding\BrandPalette::class;
    $summary = $invoice->summary;

    $companyLines = array_filter([
        $profile['address'],
        $profile['address_2'],
        trim(implode(', ', array_filter([$profile['city'], trim($profile['state'].' '.$profile['zip_code'])]))),
    ]);

    // The invoice header shows the bundled logo, never the uploaded one (CompanyProfile).
    $logo = \Shared\Infrastructure\Company\CompanyProfile::invoiceLogoDataUri();
    $phone = static fn (?string $value): string => \Shared\Support\PhoneFormatter::international($value, '');
    $contacts = array_filter([$contactEmail ?? $company['email'], $phone($company['phone']), $company['website']]);

    // Only what the company recorded is offered as a way to pay.
    $bank = array_filter([
        'Beneficiary' => $company['bank_beneficiary'],
        'Bank' => $company['bank_name'],
        'IBAN / Account' => $company['bank_iban'],
        'BIC / SWIFT' => $company['bank_bic'],
    ]);
    $note = filled($invoice->notes) ? $invoice->notes : $company['invoice_notes'];

    $money = static fn (string $amount): string => '$'.number_format((float) $amount, 2);
    $date = static fn (?string $value): string => $value === null ? '' : \Carbon\CarbonImmutable::parse($value)->format('m/d/Y');

    // A figure that is zero is left off, so a plain invoice reads plainly.
    $steps = array_filter(
        [
            'Subtotal' => $invoice->subtotal,
            'Overhead ('.$invoice->overheadPercent.'%)' => $invoice->overhead,
            'Profit ('.$invoice->profitPercent.'%)' => $invoice->profit,
            'Tax ('.$invoice->taxPercent.'%)' => $invoice->tax,
        ],
        static fn (string $amount): bool => (float) $amount > 0,
    );

    $facts = array_filter([
        'Insurer' => $invoice->insuranceCompany,
        'Claim no.' => $invoice->claimNumber,
        'Policy no.' => $invoice->policyNumber,
        'Date of loss' => $date($invoice->dateOfLoss),
    ]);

    $billTo = array_filter([$summary->billToName, $invoice->billToAddress, $phone($invoice->billToPhone), $invoice->billToEmail]);
    $shipTo = array_filter([$summary->billToName, $summary->propertyAddress]);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Invoice {{ $summary->number }} — {{ $company['name'] }}</title>
    <style>
        /* No side margins, so the tinted band runs edge to edge; each block pads itself. */
        @page {
            margin: 12mm 0 14mm 0;
        }
        body {
            margin: 0;
            font-family:
                Helvetica,
                DejaVu Sans,
                sans-serif;
            font-size: 9pt;
            color: {{ $brand::EMAIL_TEXT }};
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td,
        th {
            vertical-align: top;
            text-align: left;
        }
        .block {
            padding: 0 13mm;
        }
        .title {
            font-size: 19pt;
            font-weight: bold;
            color: {{ $brand::SECONDARY_ACCENT }};
        }
        .company {
            font-weight: bold;
            text-transform: uppercase;
            margin: 2px 0 5px 0;
        }
        .small {
            font-size: 8.5pt;
            line-height: 1.5;
        }
        .band {
            background: {{ $brand::EMAIL_BACKGROUND }};
            margin-top: 6mm;
            padding: 4mm 13mm;
        }
        .band h3 {
            font-size: 9pt;
            margin: 0 0 4px 0;
        }
        .divider {
            border-top: 1px dashed #c8d6e2;
            margin: 3mm 0;
        }
        .lines {
            margin-top: 4mm;
            table-layout: fixed;
        }
        .lines th {
            font-weight: normal;
            padding: 4px 4px;
            border-bottom: 1px solid #cfdbe6;
        }
        .lines td {
            padding: 4px 4px;
            border-bottom: 1px solid #cfdbe6;
            font-size: 8.5pt;
            line-height: 1.3;
            word-wrap: break-word;
        }
        .lines .right,
        .right {
            text-align: right;
        }
        .muted {
            color: {{ $brand::EMAIL_MUTED }};
            font-size: 8pt;
        }
        .closing {
            margin-top: 4mm;
            page-break-inside: avoid;
        }
        .totals td {
            padding: 2px 0;
            border-bottom: 1px solid #cfdbe6;
        }
        .totals .grand td {
            font-weight: bold;
            padding: 4px 0;
        }
        .totals .grand .right {
            font-size: 14pt;
        }
        .note-title {
            font-size: 11pt;
            margin: 0 0 4px 0;
        }
        .pay-title {
            font-size: 12pt;
            font-weight: bold;
            color: {{ $brand::SECONDARY_ACCENT }};
            margin: 0 0 4px 0;
        }
        .state {
            font-size: 10pt;
            font-weight: bold;
            text-transform: uppercase;
        }
    </style>
</head>
<body>
    <div class="block">
        <table>
            <tr>
                <td style="width: 34%">
                    <div class="title">INVOICE</div>
                    {{-- A copy that asks for nothing yet, or no longer, says so. --}}
                    @if ($summary->status === 'draft' || $summary->status === 'cancelled')
                        <div class="state">{{ $summary->status }}</div>
                    @endif
                    <div class="company">{{ $company['name'] }}</div>
                    <div class="small">
                        @foreach ($companyLines as $line)
                            {{ $line }}<br
                             />
                        @endforeach
                    </div>
                </td>
                <td style="width: 41%; padding-top: 11mm">
                    <div class="small">
                        @foreach ($contacts as $contact)
                            {{ $contact }}<br
                             />
                        @endforeach
                    </div>
                </td>
                <td style="width: 25%; text-align: right">
                    @if ($logo !== '')
                        <img src="{{ $logo }}" alt="{{ $company['name'] }}" style="max-width: 38mm; max-height: 24mm" />
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <div class="band">
        <table>
            <tr>
                @foreach (['Bill to' => $billTo, 'Ship to' => $shipTo] as $heading => $lines)
                    <td style="width: 50%">
                        <h3>{{ $heading }}</h3>
                        <div class="small">
                            @foreach ($lines as $line)
                                {{ $line }}<br
                                 />
                            @endforeach
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>
        <div class="divider"></div>
        <table>
            <tr>
                <td style="width: 50%">
                    <h3>Invoice details</h3>
                    <div class="small">
                        Invoice no.: {{ $summary->number }}<br />
                        Terms: Due on receipt<br />
                        Invoice date: {{ $date($summary->invoiceDate) }}<br />
                        Due date: {{ $date($summary->invoiceDate) }}
                    </div>
                </td>
                <td style="width: 50%">
                    @if ($facts !== [])
                        <h3>Claim details</h3>
                    @endif
                    <div class="small">
                        @foreach ($facts as $label => $value)
                            {{ $label }}: {{ $value }}<br
                             />
                        @endforeach
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="block">
        @if ($invoice->items === [])
            <p class="muted">This invoice has no lines yet.</p>
        @else
            <table class="lines">
                <thead>
                    <tr>
                        <th style="width: 4%">#</th>
                        <th style="width: 11%">Date</th>
                        <th style="width: 21%">Product or service</th>
                        <th style="width: 33%">Description</th>
                        <th class="right" style="width: 9%">Qty</th>
                        <th class="right" style="width: 10%">Rate</th>
                        <th class="right" style="width: 12%">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->items as $item)
                        <tr>
                            <td>{{ $loop->iteration }}.</td>
                            <td>{{ $date($item->serviceDate ?? $summary->invoiceDate) }}</td>
                            <td><strong>{{ $item->serviceName }}</strong></td>
                            <td>{!! nl2br(e((string) $item->description)) !!}</td>
                            <td class="right">{{ rtrim(rtrim($item->quantity, '0'), '.') }} {{ $item->unit }}</td>
                            <td class="right">{{ $money($item->rate) }}</td>
                            <td class="right">{{ $money($item->amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <table class="closing">
            <tr>
                <td style="width: 52%; padding-right: 8mm">
                    @if ($bank !== [])
                        <div class="pay-title">Ways to pay</div>
                        <div class="small" style="margin-bottom: 4mm">
                            @foreach ($bank as $label => $value)
                                {{ $label }}: {{ $value }}<br
                                 />
                            @endforeach
                        </div>
                    @endif
                    @if (filled($note))
                        <div class="note-title">Note to customer</div>
                        <div class="small">{!! nl2br(e($note)) !!}</div>
                    @endif
                </td>
                <td style="width: 48%">
                    <table class="totals">
                        @if (count($steps) > 1)
                            @foreach ($steps as $label => $amount)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td class="right">{{ $money($amount) }}</td>
                                </tr>
                            @endforeach
                        @endif
                        <tr class="grand">
                            <td>Total</td>
                            <td class="right">{{ $money($summary->total) }}</td>
                        </tr>
                        @if ((float) $summary->amountPaid > 0)
                            <tr>
                                <td>Payment</td>
                                <td class="right">-{{ $money($summary->amountPaid) }}</td>
                            </tr>
                        @endif
                        <tr class="grand">
                            <td>Balance due</td>
                            <td class="right">{{ $money($summary->balanceDue) }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
