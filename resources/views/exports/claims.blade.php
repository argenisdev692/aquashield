{{--
    Claim export for dompdf.
    $columns: list<string> header labels
    $rows: iterable of sanitised cells, lazy
--}}
@extends('exports.pdf.layout')

@section('content')
    @include('exports.pdf.chunked-table', [
        'widths' => [8, 9, 9, 11, 16, 8, 9, 7, 9, 8, 6],
        'empty' => 'No claims match the selected filters.',
    ])
@endsection
