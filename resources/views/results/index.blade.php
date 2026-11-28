@php
    $fmt = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    $scoredSections = collect($board['sections'])->filter(fn ($s) => in_array($s['id'], $board['scored'], true));
    $sortLink = fn ($sort) => route('results.index', array_filter(array_merge($query, ['sort' => $sort, 'dir' => ($query['sort'] ?? 'rank') === $sort && ($query['dir'] ?? 'asc') === 'asc' ? 'desc' : 'asc'])));
@endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl leading-tight">Results</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-center gap-4">
                <span class="font-semibold" data-results-status>{{ $board['published'] ? 'Published' : 'Not published' }}</span>
                <x-help key="results.visibility" />
                @if ($board['provisional'])
                    <span class="text-sm text-amber-700">Provisional <x-help key="results.provisional" /></span>
                @endif
                @if (! $board['full'])
                    <span class="text-sm text-gray-600">Showing your own delegation and moderated sections only.</span>
                @endif
                <span class="ml-auto flex gap-2">
                    <a class="btn btn-primary" href="{{ route('results.csv', array_filter($query)) }}">CSV</a> <x-help key="results.export_csv" />
                    <a class="btn btn-primary" href="{{ route('results.pdf', array_filter($query)) }}">PDF</a> <x-help key="results.export_pdf" />
                </span>
            </div>

            <form method="GET" action="{{ route('results.index') }}" class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-end gap-4">
                <label>Delegation
                    <select name="delegation" class="form-select">
                        <option value="">All</option>
                        @foreach ($board['delegations'] as $id => $name)
                            <option value="{{ $id }}" @selected((string) ($query['delegation'] ?? '') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Section
                    <select name="section" class="form-select">
                        <option value="">All sections</option>
                        @foreach ($board['sections'] as $s)
                            <option value="{{ $s['id'] }}" @selected((string) ($query['section'] ?? '') === (string) $s['id'])>{{ $s['title'] }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="btn btn-primary">Filter</button> <x-help key="results.filter" />
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="table-auto w-full" data-results-table>
                    <thead>
                        <tr>
                            <th class="border px-4 py-2"><a href="{{ $sortLink('rank') }}">Rank</a> <x-help key="results.rank" /></th>
                            <th class="border px-4 py-2"><a href="{{ $sortLink('name') }}">Student</a></th>
                            <th class="border px-4 py-2"><a href="{{ $sortLink('delegation') }}">Delegation</a></th>
                            @foreach ($scoredSections as $s)
                                <th class="border px-4 py-2">{{ $s['title'] }}</th>
                            @endforeach
                            <th class="border px-4 py-2"><a href="{{ $sortLink('total') }}">Total</a></th>
                            <th class="border px-4 py-2"><a href="{{ $sortLink('percent') }}">%</a> <x-help key="results.percent" /></th>
                            @if ($board['medals']['enabled'])
                                <th class="border px-4 py-2">Medal <x-help key="results.medal_column" /></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($board['rows'] as $r)
                            <tr data-student="{{ $r['serial'] }}">
                                <td class="border px-4 py-2" data-rank>{{ $r['rank'] }}</td>
                                <td class="border px-4 py-2">{{ $r['name'] }} <span class="text-xs text-gray-500">{{ $r['serial'] }}</span></td>
                                <td class="border px-4 py-2">{{ $r['delegation'] }}</td>
                                @foreach ($scoredSections as $s)
                                    @php $cell = $r['sections'][$s['id']]; @endphp
                                    <td class="border px-4 py-2">
                                        @if ($cell['shown'])
                                            {{ $fmt($cell['marks']) }}
                                        @else
                                            <span class="text-xs text-gray-500">provisional</span>
                                        @endif
                                        @if ($cell['shown'] && $cell['state'] !== 'moderated')
                                            <span class="text-xs text-amber-700">({{ $cell['state'] }})</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="border px-4 py-2" data-total>{{ $fmt($r['total']) }}</td>
                                <td class="border px-4 py-2">{{ $r['percent'] === null ? '' : $fmt($r['percent']) }}</td>
                                @if ($board['medals']['enabled'])
                                    <td class="border px-4 py-2">{{ $r['medal'] }}</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ 5 + $scoredSections->count() }}" class="border px-4 py-2 text-center text-gray-500">No students to show.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($board['medals']['enabled'])
                <p class="text-sm text-gray-600" data-medal-cutoffs>Medals for ranks up to: gold {{ $board['medals']['cutoffs']['gold'] }}, silver {{ $board['medals']['cutoffs']['silver'] }}, bronze {{ $board['medals']['cutoffs']['bronze'] }} (of {{ $board['ranked'] }} ranked students).</p>
            @endif

            <div class="bg-white shadow-sm sm:rounded-lg p-4 overflow-x-auto">
                <h3 class="font-semibold mb-2">Delegations <x-help key="results.summary" /></h3>
                <table class="table-auto w-full" data-results-summary>
                    <thead><tr><th class="border px-4 py-2">Delegation</th><th class="border px-4 py-2">Students</th><th class="border px-4 py-2">With marks</th><th class="border px-4 py-2">Average</th><th class="border px-4 py-2">Best</th></tr></thead>
                    <tbody>
                        @foreach ($board['summary'] as $d)
                            <tr>
                                <td class="border px-4 py-2">{{ $d['delegation'] }}</td>
                                <td class="border px-4 py-2">{{ $d['students'] }}</td>
                                <td class="border px-4 py-2">{{ $d['ranked'] }}</td>
                                <td class="border px-4 py-2">{{ $fmt($d['average']) }}</td>
                                <td class="border px-4 py-2">{{ $fmt($d['best']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($board['host'])
                <div class="bg-white shadow-sm sm:rounded-lg p-4 space-y-4">
                    @if (! $board['published'])
                        <form method="POST" action="{{ route('results.publish') }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @if (count($pending))
                                <span class="text-sm text-amber-700">{{ count($pending) }} delegation and section pairs are not moderated yet.</span>
                                <input type="text" name="reason" maxlength="250" placeholder="Override reason" class="form-input">
                            @endif
                            <button type="submit" class="bg-green-500 hover:bg-green-700 text-black font-bold py-2 px-4 rounded">Publish results</button> <x-help key="results.publish" />
                        </form>
                    @else
                        <form method="POST" action="{{ route('results.unpublish') }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="text" name="reason" required minlength="3" maxlength="250" placeholder="Reason" class="form-input">
                            <button type="submit" class="bg-red-500 hover:bg-red-700 text-black font-bold py-2 px-4 rounded">Unpublish</button> <x-help key="results.unpublish" />
                        </form>
                    @endif

                    <form method="POST" action="{{ route('results.medals') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <label class="flex items-center gap-1"><input type="checkbox" name="enabled" value="1" @checked($board['medals']['rules']['enabled'])> Medals <x-help key="results.medals" /></label>
                        @foreach (['gold', 'silver', 'bronze'] as $tier)
                            <label>{{ ucfirst($tier) }} %<input type="number" step="0.1" min="0" max="100" name="{{ $tier }}" value="{{ $board['medals']['rules'][$tier] }}" class="form-input w-24"></label>
                        @endforeach
                        <label class="flex items-center gap-1"><input type="checkbox" name="honourable_mention" value="1" @checked($board['medals']['rules']['honourable_mention'])> Honourable mention</label>
                        <button type="submit" class="btn btn-primary">Save medal rules</button>
                    </form>

                    @if ($events->isNotEmpty())
                        <div>
                            <h3 class="font-semibold">History <x-help key="results.history" /></h3>
                            <ul class="text-sm text-gray-700">
                                @foreach ($events as $e)
                                    <li>{{ $e->created_at }}: {{ $e->action === 'results.publish' ? 'published' : 'unpublished' }} by {{ $e->actor_name ?? 'a removed user' }}@if ($e->reason) ({{ $e->reason }})@endif</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
