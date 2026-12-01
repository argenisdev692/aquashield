@extends('exports.pdf.layout')

@section('content')
    <table class="data">
        <thead>
            <tr>
                <th>Topic</th>
                <th>Funnel Stage</th>
                <th>Platform</th>
                <th>Campaign Status</th>
                <th>Success Probability</th>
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
                    <td colspan="8" style="text-align: center; color: #7a8fa8; padding: 8mm">
                        No campaigns match the selected filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
