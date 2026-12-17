{{--
    Customer export for dompdf.
    $columns: list<string> header labels
    $rows: iterable of sanitised cells, lazy
--}}
@extends('exports.pdf.layout')

@section('content')
    @include('exports.pdf.chunked-table', [
        'widths' => [11, 13, 22, 12, 12, 11, 9, 10],
        'empty' => 'No customers match the selected filters.',
    ])
@endsection
