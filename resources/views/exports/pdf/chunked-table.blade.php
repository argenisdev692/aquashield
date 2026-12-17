{{--
    A long list as short tables, for dompdf: its memory grows far faster than the
    row count of one table (measured 2026-12-17, 1 000 rows: 672 MB as one table,
    234 MB as tables of 30). Fixed widths keep the columns aligned between them.
    $columns: list<string> header labels
    $widths: list<int> percent per column, in the same order
    $rows: iterable of sanitised cells
    $empty: string shown when there is no row
--}}
@php
    $chunks = array_chunk(is_array($rows) ? $rows : iterator_to_array($rows, false), 30);
@endphp

@forelse ($chunks as $chunk)
    <table class="data" style="table-layout: fixed; margin-top: 0">
        <thead>
            <tr>
                @foreach ($columns as $index => $label)
                    <th style="width: {{ $widths[$index] }}%; word-wrap: break-word">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($chunk as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td style="word-wrap: break-word">{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@empty
    <p class="note">{{ $empty }}</p>
@endforelse
