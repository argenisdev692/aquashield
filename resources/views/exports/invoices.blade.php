{{--
    Invoice list export for dompdf.
    $columns: list<string> header labels
    $rows: iterable of sanitised cells, lazy
--}}
@extends('exports.pdf.layout')

@section('content')
    @include('exports.pdf.chunked-table', [
        'widths' => [10, 11, 12, 18, 9, 11, 10, 11, 8],
        'empty' => 'No invoices match the selected filters.',
    ])
@endsection
