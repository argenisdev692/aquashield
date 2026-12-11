{{--
    Document template export for dompdf, both kinds.
    $columns: list<string> header labels
    $rows: iterable of sanitised cells, lazy
--}}
@extends('exports.pdf.layout')

@section('content')
    <table class="data">
        <thead>
            <tr>
                @foreach ($columns as $label)
                    <th>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}">No templates match the selected filters.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
