@php
    $fmt = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    $scoredSections = collect($board['sections'])->filter(fn ($s) => in_array($s['id'], $board['scored'], true));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9pt; color: #000; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #444; padding: 3px 5px; text-align: left; }
        th { background: #eee; }
        .note { margin: 6px 0; font-size: 8pt; }
    </style>
</head>
<body>
    <h2>Results</h2>
    <p class="note">{{ $board['published'] ? 'Published results.' : 'Not published.' }}{{ $board['provisional'] ? ' Provisional: marks may still change.' : '' }}{{ $board['full'] ? '' : ' Own delegation and moderated sections only.' }}</p>
    <table>
        <thead>
            <tr>
                <th>Rank</th><th>Student</th><th>Delegation</th>
                @foreach ($scoredSections as $s)<th>{{ $s['title'] }}</th>@endforeach
                <th>Total</th><th>%</th>@if ($board['medals']['enabled'])<th>Medal</th>@endif
            </tr>
        </thead>
        <tbody>
            @foreach ($board['rows'] as $r)
                <tr>
                    <td>{{ $r['rank'] }}</td><td>{{ $r['name'] }} ({{ $r['serial'] }})</td><td>{{ $r['delegation'] }}</td>
                    @foreach ($scoredSections as $s)<td>{{ $fmt($r['sections'][$s['id']]['marks']) }}</td>@endforeach
                    <td>{{ $fmt($r['total']) }}</td><td>{{ $fmt($r['percent']) }}</td>@if ($board['medals']['enabled'])<td>{{ $r['medal'] }}</td>@endif
                </tr>
            @endforeach
        </tbody>
    </table>
    <h3>Delegations</h3>
    <table>
        <thead><tr><th>Delegation</th><th>Students</th><th>With marks</th><th>Average</th><th>Best</th></tr></thead>
        <tbody>
            @foreach ($board['summary'] as $d)
                <tr><td>{{ $d['delegation'] }}</td><td>{{ $d['students'] }}</td><td>{{ $d['ranked'] }}</td><td>{{ $fmt($d['average']) }}</td><td>{{ $fmt($d['best']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
