{{--
    The printed scope sheet (US Letter). Rendered by Modules\ScopeSheets\Support\ScopeSheetPdf
    through HtmlPdfPort: dompdf, no remote files, no PHP, no flex or grid. Every picture
    arrives as a data URI. `$company` comes from the view composer in SharedServiceProvider.
--}}
@php
    $brand = \Shared\Infrastructure\Branding\BrandPalette::class;
    $clients = $claim['client_names'] ?? '';
    $address = implode(', ', array_filter([
        $claim['address'] ?? '',
        $claim['address_2'] ?? '',
        $claim['city'] ?? '',
        trim(($claim['state'] ?? '').' '.($claim['postal_code'] ?? '')),
    ]));
    $facts = [
        'Name' => $clients,
        'Address' => $address,
        'Phone' => ($claim['primary_client_cell'] ?? '') ?: ($claim['primary_client_phone'] ?? ''),
        'Insurance company' => $claim['insurance_company'] ?? '',
        'Policy number' => $claim['policy_number'] ?? '',
        'Claim number' => $claim['claim_number'] ?? '',
        'Cause of loss' => ($claim['cause_of_loss'] ?? '') ?: ($claim['type_damage'] ?? ''),
        'Affected areas' => $affectedAreas,
        'Date of loss' => $claim['date_of_loss'] ?? '',
    ];
    // A picture keeps its shape inside the box it is given.
    $fit = static function (array $photo, int $width, int $height): array {
        $scale = min($width / max(1, $photo['width']), $height / max(1, $photo['height']));

        return [(int) floor($photo['width'] * $scale), (int) floor($photo['height'] * $scale)];
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Scope Sheet - {{ $clients }}</title>
    <style>
        @page {
            margin: 124px 44px 72px 44px;
        }
        body {
            margin: 0;
            font-family:
                DejaVu Sans,
                sans-serif;
            font-size: 11px;
            color: {{ $brand::EMAIL_TEXT }};
        }
        .header {
            position: fixed;
            top: -100px;
            left: 0;
            right: 0;
            height: 82px;
            border-bottom: 3px solid {{ $brand::PRIMARY_ACCENT }};
        }
        .header table {
            width: 100%;
            border-collapse: collapse;
        }
        .header td {
            vertical-align: middle;
        }
        .contractor {
            text-align: right;
            font-size: 9.5px;
            line-height: 1.5;
        }
        .contractor strong {
            font-size: 12px;
            color: {{ $brand::SURFACE }};
        }
        .footer {
            position: fixed;
            bottom: -44px;
            left: 0;
            right: 0;
            border-top: 1px solid #e2eaf1;
            padding-top: 6px;
            font-size: 8.5px;
            color: {{ $brand::EMAIL_MUTED }};
            text-align: right;
        }
        .page-number:after {
            content: counter(page);
        }
        .page-break {
            page-break-before: always;
        }
        h1 {
            margin: 0 0 14px 0;
            text-align: center;
            font-size: 18px;
            letter-spacing: 1px;
            color: {{ $brand::SURFACE }};
        }
        h2 {
            margin: 0 0 12px 0;
            padding: 7px 12px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #ffffff;
            background: {{ $brand::SURFACE }};
            border-left: 4px solid {{ $brand::PRIMARY_ACCENT }};
        }
        .facts {
            width: 100%;
            border-collapse: collapse;
        }
        .facts th,
        .facts td {
            border: 1px solid #cfdbe6;
            padding: 6px 10px;
            text-align: left;
            vertical-align: top;
        }
        .facts th {
            width: 150px;
            background: {{ $brand::EMAIL_BACKGROUND }};
            color: {{ $brand::EMAIL_MUTED }};
        }
        .facts td {
            font-weight: bold;
        }
        .text-block {
            margin-top: 10px;
            padding: 9px 12px;
            background: {{ $brand::EMAIL_BACKGROUND }};
            border-left: 3px solid {{ $brand::PRIMARY_ACCENT }};
            line-height: 1.5;
            white-space: pre-wrap;
        }
        .cover {
            margin-top: 16px;
            text-align: center;
        }
        .photos {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .photos td {
            height: 310px;
            padding: 5px;
            text-align: center;
            vertical-align: middle;
        }
        .signatures {
            width: 100%;
            margin-top: 60px;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .signatures td {
            border: 1px solid #cfdbe6;
            padding: 20px 14px;
            text-align: center;
            vertical-align: bottom;
        }
        .signature-space {
            height: 62px;
        }
        .signature-line {
            width: 75%;
            margin: 0 auto 8px auto;
            border-top: 1px solid {{ $brand::EMAIL_TEXT }};
        }
        .signature-name {
            font-size: 13px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    @if (! empty($company['logo_dark_data_uri']))
                        <img src="{{ $company['logo_dark_data_uri'] }}" style="height: 58px" alt="" />
                    @endif
                </td>
                <td class="contractor">
                    <strong>{{ $company['name'] }}</strong><br />
                    @if (! empty($company['address']))
                        {{ $company['address'] }}<br
                         />
                    @endif
                    @if (! empty($company['email']))
                        {{ $company['email'] }}<br
                         />
                    @endif
                    {{ $company['phone'] }}
                </td>
            </tr>
        </table>
    </div>

    <div class="footer">Scope Sheet - {{ $clients }} - Page <span class="page-number"></span></div>

    <h1>SCOPE SHEET</h1>
    <h2>Information</h2>
    <table class="facts">
        @foreach ($facts as $label => $value)
            <tr>
                <th>{{ $label }}</th>
                <td>{{ $value }}</td>
            </tr>
        @endforeach
    </table>
    @if ($description !== '')
        <div class="text-block">{{ $description }}</div>
    @endif
    @if ($cover !== null)
        @php [$width, $height] = $fit($cover, 700, 330); @endphp
        <div class="cover">
            <img src="{{ $cover['src'] }}" width="{{ $width }}" height="{{ $height }}" alt="" />
        </div>
    @endif

    @foreach ($presentationPages as $page)
        <div class="page-break"></div>
        <h2>Presentation</h2>
        <table class="photos">
            @foreach (array_chunk($page, 2) as $row)
                <tr>
                    @foreach ($row as $photo)
                        @php [$width, $height] = $fit($photo, 350, 300); @endphp
                        <td><img src="{{ $photo['src'] }}" width="{{ $width }}" height="{{ $height }}" alt="" /></td>
                    @endforeach
                    @if (count($row) === 1)
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endforeach

    @foreach ($areas as $area)
        <div class="page-break"></div>
        <h2>{{ $area['title'] }}</h2>
        @foreach ($area['pages'] as $page)
            @if (! $loop->first)
                <div class="page-break"></div>
                <h2>{{ $area['title'] }} - page {{ $loop->iteration }} of {{ $loop->count }}</h2>
            @endif
            <table class="photos">
                @foreach (array_chunk($page, 2) as $row)
                    <tr>
                        @foreach ($row as $photo)
                            @php [$width, $height] = $fit($photo, 350, 300); @endphp
                            <td>
                                <img src="{{ $photo['src'] }}" width="{{ $width }}" height="{{ $height }}" alt="" />
                            </td>
                        @endforeach
                        @if (count($row) === 1)
                            <td></td>
                        @endif
                    </tr>
                @endforeach
            </table>
        @endforeach
        @if ($area['notes'] !== '')
            <div class="text-block"><strong>Notes:</strong> {{ $area['notes'] }}</div>
        @endif
    @endforeach

    <div class="page-break"></div>
    <h2>Signatures</h2>
    <table class="signatures">
        <tr>
            <td>
                <div class="signature-space"></div>
                <div class="signature-line"></div>
                <div class="signature-name">{{ $inspector }}</div>
                <div>Inspector</div>
                <div>Date <strong>{{ $date }}</strong></div>
            </td>
            <td>
                <div class="signature-space">
                    @if (($claim['signature_image'] ?? '') !== '')
                        <img src="{{ $claim['signature_image'] }}" style="height: 58px" alt="" />
                    @endif
                </div>
                <div class="signature-line"></div>
                <div class="signature-name">{{ ($claim['signature_name'] ?? '') ?: $company['name'] }}</div>
                <div>{{ ($claim['signature_name'] ?? '') !== '' ? $company['name'] : 'Company' }}</div>
                <div>Date <strong>{{ $date }}</strong></div>
            </td>
        </tr>
    </table>
</body>
</html>
