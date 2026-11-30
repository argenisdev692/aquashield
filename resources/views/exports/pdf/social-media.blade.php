@extends('exports.pdf.layout')

@section('content')
    <table class="data">
        <thead>
            <tr>
                <th>Topic</th>
                <th>Funnel Stage</th>
                <th>Content Status</th>
                <th>Overall Score</th>
                <th>Scores Passed</th>
                <th>Created</th>
                <th>Status</th>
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
                    <td colspan="7" style="text-align: center; color: #7a8fa8; padding: 8mm">
                        No social media content matches the selected filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
