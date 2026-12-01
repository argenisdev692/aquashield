@extends('exports.pdf.layout')

@section('content')
    <h1>{{ $campaign->headline ?: $campaign->topic }}</h1>

    <table class="detail">
        <tr>
            <td class="label">Topic</td>
            <td class="value">{{ $campaign->topic }}</td>
        </tr>
        <tr>
            <td class="label">Angle</td>
            <td class="value">{{ $campaign->angle ?: '—' }}</td>
        </tr>
        <tr>
            <td class="label">Audience</td>
            <td class="value">{{ $campaign->audience ?: '—' }}</td>
        </tr>
        <tr>
            <td class="label">Funnel stage</td>
            <td class="value">{{ strtoupper($campaign->funnelStage->value) }}</td>
        </tr>
        <tr>
            <td class="label">Platform</td>
            <td class="value">
                {{ ucfirst($campaign->platform->value) }} · {{ str_replace('_', ' ', ucfirst($campaign->adFormat->value)) }}
            </td>
        </tr>
        <tr>
            <td class="label">Language</td>
            <td class="value">{{ strtoupper($campaign->language->value) }}</td>
        </tr>
        <tr>
            <td class="label">Status</td>
            <td class="value">
                <span class="badge">{{ str_replace('_', ' ', $campaign->status->value) }}</span>
            </td>
        </tr>
        <tr>
            <td class="label">Success probability</td>
            <td class="value">
                @if ($campaign->overallScoreAvg !== null)
                    {{ $campaign->overallScoreAvg }}% ({{ $campaign->successProbabilityLabel }})
                @else
                    Not evaluated
                @endif
            </td>
        </tr>
    </table>

    <h2>Primary text</h2>
    <p>{{ $campaign->primaryText ?: '—' }}</p>

    @if ($campaign->description)
        <h2>Description</h2>
        <p>{{ $campaign->description }}</p>
    @endif

    <h2>Call to action</h2>
    <p>{{ $campaign->callToAction ?: '—' }}</p>

    @if (! empty($campaign->hashtags))
        <h2>Hashtags</h2>
        <p>{{ implode(' ', $campaign->hashtags) }}</p>
    @endif

    @php
        $scoreRows = [
            'Audience fit' => $campaign->audienceFitScore,
            'Virality' => $campaign->viralityScore,
            'ROI potential' => $campaign->roiPotentialScore,
            'Lead quality' => $campaign->leadQualityScore,
            'Trend relevance' => $campaign->trendRelevanceScore,
        ];
    @endphp

    <h2>Quality scores</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Dimension</th>
                <th>Score</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($scoreRows as $label => $value)
                <tr>
                    <td>{{ $label }}</td>
                    <td>{{ $value === null ? '—' : $value.' / 100' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (! empty($campaign->leadFormQuestions))
        <h2>Lead form questions</h2>
        <table class="data">
            <tbody>
                @foreach ($campaign->leadFormQuestions as $question)
                    <tr>
                        <td>{{ $question }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (! empty($campaign->targetingSuggestions))
        <h2>Targeting suggestions</h2>
        <table class="data">
            <tbody>
                @foreach ($campaign->targetingSuggestions as $suggestion)
                    <tr>
                        <td>{{ $suggestion }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($campaign->qualityWarning && $campaign->qualityWarningMessage)
        <div class="note">{{ $campaign->qualityWarningMessage }}</div>
    @endif
@endsection
