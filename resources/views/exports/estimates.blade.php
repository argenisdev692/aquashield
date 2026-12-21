{{--
    Estimate list export for dompdf.
    $columns: list<string> header labels
    $rows: iterable of sanitised cells, lazy
--}}
@extends('exports.pdf.layout')

@section('content')
    @include('exports.pdf.chunked-table', [
        'widths' => [12, 13, 20, 10, 8, 10, 10, 9, 8],
        'empty' => 'No estimates match the selected filters.',
    ])
@endsection
