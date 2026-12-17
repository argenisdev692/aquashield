{{--
    Property export for dompdf.
    $columns: list<string> header labels
    $rows: iterable of sanitised cells, lazy
--}}
@extends('exports.pdf.layout')

@section('content')
    @include('exports.pdf.chunked-table', [
        'widths' => [24, 10, 14, 8, 9, 8, 9, 18],
        'empty' => 'No properties match the selected filters.',
    ])
@endsection
