@php
    $fmt = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    $scoredSections = collect($board['sections'])->filter(fn ($s) => in_array($s['id'], $board['scored'], true));
    $script = \App\Support\PdfFont::detect($board, trans('results'), trans('pdf'));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
    {!! \App\Support\PdfFont::fontFace($script) !!}
        body { font-family: {!! \App\Support\PdfFont::family($script) !!}; font-size: 9pt; color: #000; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #444; padding: 3px 5px; text-align: left; }
        th { background: #eee; }
        .note { margin: 6px 0; font-size: 8pt; }
    </style>
</head>
<body>
    <h2>{{ __('results.results') }}</h2>
    <p class="note">{{ implode(' ', array_filter([$board['published'] ? __('pdf.published_results') : __('pdf.not_published'), $board['provisional'] ? __('pdf.provisional_note') : '', $board['full'] ? '' : __('pdf.own_delegation_only')])) }}</p>
    <table>
        <thead>
            <tr>
                <th>{{ __('results.rank') }}</th><th>{{ __('results.student') }}</th><th>{{ __('results.delegation') }}</th>
                @foreach ($scoredSections as $s)<th>{{ $s['title'] }}</th>@endforeach
                <th>{{ __('results.total') }}</th><th>%</th>@if ($board['medals']['enabled'])<th>{{ __('results.medal') }}</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($board['rows'] as $r)
                <tr>
                    <td>{{ $r['rank'] }}</td><td>{{ $r['name'] }} ({{ $r['serial'] }})</td><td>{{ $r['delegation'] }}</td>
                    @foreach ($scoredSections as $s)<td>{{ $fmt($r['sections'][$s['id']]['marks']) }}</td>@endforeach
                    <td>{{ $fmt($r['total']) }}</td><td>{{ $fmt($r['percent']) }}</td>@if ($board['medals']['enabled'])<td>{{ $r['medal'] ? __('results.medal_'.str_replace(' ', '_', $r['medal'])) : '' }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
    <h3>{{ __('results.delegations') }}</h3>
    <table>
        <thead><tr><th>{{ __('results.delegation') }}</th><th>{{ __('results.students') }}</th><th>{{ __('results.with_marks') }}</th><th>{{ __('results.average') }}</th><th>{{ __('results.best') }}</th></tr></thead>
        <tbody>
            @foreach ($board['summary'] as $d)
                <tr><td>{{ $d['delegation'] }}</td><td>{{ $d['students'] }}</td><td>{{ $d['ranked'] }}</td><td>{{ $fmt($d['average']) }}</td><td>{{ $fmt($d['best']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
