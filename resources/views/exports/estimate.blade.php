{{--
    One estimate as the company's customer document: letterhead, a tinted "Bill to" band, the lines
    and the totals. It stands alone, not on `exports.pdf.layout`, which is the list report design.

    $estimate: Modules\Estimates\Data\EstimateDetailData
    $date: string the estimate date
    $billTo: array{name: ?string, lines: list<string>}
    $claimFacts: array<string, string|null>
--}}
@php
    $company = \Shared\Infrastructure\Company\CompanyProfile::pdfBranding();
    $profile = \Shared\Infrastructure\Company\CompanyProfile::data();
    $brand = \Shared\Infrastructure\Branding\BrandPalette::class;

    $companyLines = array_filter([
        $profile['address'],
        $profile['address_2'],
        trim(implode(', ', array_filter([$profile['city'], trim($profile['state'].' '.$profile['zip_code'])]))),
    ]);

    $money = static fn (string $amount): string => '$'.number_format((float) $amount, 2);

    // Lines in their saved order, a heading wherever the section changes (as the screen does):
    // grouping by name would pull a later line up under an earlier heading.
    $number = 0;
    $rows = [];
    $current = null;
    foreach ($estimate->items as $item) {
        $section = $item->section ?? '';
        if ($section !== $current) {
            // Lines with no section that follow a section get their own heading, so they
            // are not read as part of the one above.
            if ($section !== '' || $current !== null) {
                $rows[] = ['section' => $section !== '' ? $section : 'Other'];
            }
            $current = $section;
        }
        $rows[] = ['number' => ++$number, 'item' => $item];
    }

    // A figure that is zero is left off, so a plain estimate reads plainly.
    $steps = array_filter(
        [
            'Subtotal' => $estimate->subtotal,
            'Overhead ('.$estimate->overheadPercent.'%)' => $estimate->overhead,
            'Profit ('.$estimate->profitPercent.'%)' => $estimate->profit,
            'Tax ('.$estimate->taxPercent.'%)' => $estimate->tax,
        ],
        static fn (string $amount): bool => (float) $amount > 0,
    );
    $hasDepreciation = (float) $estimate->depreciation > 0;
    $hasDeductible = (float) $estimate->deductible > 0;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Estimate {{ $estimate->summary->number }} — {{ $company['name'] }}</title>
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
        .lines .section {
            font-weight: bold;
            background: {{ $brand::EMAIL_BACKGROUND }};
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
    </style>
</head>
<body>
    <div class="block">
        <table>
            <tr>
                <td style="width: 34%">
                    <div class="title">ESTIMATE</div>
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
                        @foreach (array_filter([$company['email'], $company['phone'], $company['website']]) as $contact)
                            {{ $contact }}<br
                             />
                        @endforeach
                    </div>
                </td>
                <td style="width: 25%; text-align: right">
                    @if ($company['logo_dark_data_uri'] !== '')
                        <img
                            src="{{ $company['logo_dark_data_uri'] }}"
                            alt="{{ $company['name'] }}"
                            style="max-width: 38mm; max-height: 24mm"
                        />
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <div class="band">
        <table>
            <tr>
                @foreach (['Bill to', 'Ship to'] as $heading)
                    <td style="width: 50%">
                        <h3>{{ $heading }}</h3>
                        <div class="small">
                            @if (filled($billTo['name']))
                                {{ $billTo['name'] }}<br
                                 />
                            @endif
                            @foreach ($billTo['lines'] as $line)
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
                    <h3>Estimate details</h3>
                    <div class="small">
                        Estimate no.: {{ $estimate->summary->number }}<br />
                        Estimate date: {{ $date }}<br />
                        Type: {{ ucfirst($estimate->summary->type) }}<br />
                        Status: {{ ucfirst($estimate->summary->status) }}
                    </div>
                </td>
                <td style="width: 50%">
                    <h3>Claim details</h3>
                    <div class="small">
                        @foreach (array_filter($claimFacts) as $label => $value)
                            {{ $label }}: {{ $value }}<br
                             />
                        @endforeach
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="block">
        @if ($rows === [])
            <p class="muted">This estimate has no lines yet.</p>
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
                    @foreach ($rows as $row)
                        @isset($row['section'])
                            <tr>
                                <td class="section" colspan="7">{{ $row['section'] }}</td>
                            </tr>
                        @else
                            @php $item = $row['item']; @endphp
                            <tr>
                                <td>{{ $row['number'] }}.</td>
                                <td>{{ $date }}</td>
                                <td><strong>{{ $item->name }}</strong></td>
                                <td>
                                    {!! nl2br(e((string) $item->description)) !!}
                                    @if ((float) $item->depreciation > 0)
                                        <div class="muted">Depreciation: {{ $money($item->depreciation) }}</div>
                                    @endif
                                </td>
                                <td class="right">{{ rtrim(rtrim($item->quantity, '0'), '.') }} {{ $item->unit }}</td>
                                <td class="right">{{ $money($item->unitPrice) }}</td>
                                <td class="right">{{ $money($item->amount) }}</td>
                            </tr>
                        @endisset
                    @endforeach
                </tbody>
            </table>
        @endif

        <table class="closing">
            <tr>
                <td style="width: 52%; padding-right: 8mm">
                    @if (filled($estimate->notes))
                        <div class="note-title">Note to customer</div>
                        <div class="small">{!! nl2br(e($estimate->notes)) !!}</div>
                    @endif
                </td>
                <td style="width: 48%">
                    <table class="totals">
                        @foreach ($steps as $label => $amount)
                            <tr>
                                <td>{{ $label }}</td>
                                <td class="right">{{ $money($amount) }}</td>
                            </tr>
                        @endforeach
                        <tr class="grand">
                            <td>{{ $hasDepreciation || $hasDeductible ? 'Total (RCV)' : 'Total' }}</td>
                            <td class="right">{{ $money($estimate->total) }}</td>
                        </tr>
                        @if ($hasDepreciation)
                            <tr>
                                <td>Less depreciation</td>
                                <td class="right">-{{ $money($estimate->depreciation) }}</td>
                            </tr>
                            <tr>
                                <td>Actual cash value (ACV)</td>
                                <td class="right">{{ $money($estimate->actualCashValue) }}</td>
                            </tr>
                        @endif
                        @if ($hasDeductible)
                            <tr>
                                <td>Less deductible</td>
                                <td class="right">-{{ $money($estimate->deductible) }}</td>
                            </tr>
                        @endif
                        @if ($hasDepreciation || $hasDeductible)
                            <tr class="grand">
                                <td>Net</td>
                                <td class="right">{{ $money($estimate->net) }}</td>
                            </tr>
                        @endif
                    </table>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
