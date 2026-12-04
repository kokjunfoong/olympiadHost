@php
    $fmt = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    $scoredSections = collect($board['sections'])->filter(fn ($s) => in_array($s['id'], $board['scored'], true));
    $sortLink = fn ($sort) => route('results.index', array_filter(array_merge($query, ['sort' => $sort, 'dir' => ($query['sort'] ?? 'rank') === $sort && ($query['dir'] ?? 'asc') === 'asc' ? 'desc' : 'asc'])));
@endphp
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('results.results')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-center gap-4 dark:bg-gray-800 dark:text-gray-200">
                <span class="font-semibold" data-results-status>{{ $board['published'] ? __('results.status_published') : __('results.status_not_published') }}</span>
                <x-help key="results.visibility" />
                @if ($board['provisional'])
                    <span class="text-sm text-amber-700 dark:text-amber-400">{{ __('results.provisional') }} <x-help key="results.provisional" /></span>
                @endif
                @if (! $board['full'])
                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ __('results.showing_your_own_delegation_and') }}</span>
                @endif
                <span class="ml-auto flex gap-2">
                    <a class="btn btn-primary" href="{{ route('results.csv', array_filter($query)) }}">{{ __('results.csv') }}</a> <x-help key="results.export_csv" />
                    <a class="btn btn-primary" href="{{ route('results.xlsx', array_filter($query)) }}">{{ __('results.xlsx') }}</a> <x-help key="results.export_xlsx" />
                    <a class="btn btn-primary" href="{{ route('results.pdf', array_filter($query)) }}">{{ __('results.pdf') }}</a> <x-help key="results.export_pdf" />
                </span>
            </div>

            <form method="GET" action="{{ route('results.index') }}" class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-end gap-4 dark:bg-gray-800 dark:text-gray-200">
                <label>{{ __('results.delegation') }}
                    <select name="delegation" class="form-select">
                        <option value="">{{ __('results.all') }}</option>
                        @foreach ($board['delegations'] as $id => $name)
                            <option value="{{ $id }}" @selected((string) ($query['delegation'] ?? '') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('results.section') }}
                    <select name="section" class="form-select">
                        <option value="">{{ __('results.all_sections') }}</option>
                        @foreach ($board['sections'] as $s)
                            <option value="{{ $s['id'] }}" @selected((string) ($query['section'] ?? '') === (string) $s['id'])>{{ $s['title'] }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="btn btn-primary">{{ __('results.filter') }}</button> <x-help key="results.filter" />
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto dark:bg-gray-800 dark:text-gray-200 scroll-cue">
                <table class="table-auto w-full" data-results-table>
                    <thead>
                        <tr>
                            <th class="border px-4 py-2 border-gray-200 dark:border-gray-600"><a href="{{ $sortLink('rank') }}">{{ __('results.rank') }}</a> <x-help key="results.rank" /></th>
                            <th class="border px-4 py-2 border-gray-200 dark:border-gray-600"><a href="{{ $sortLink('name') }}">{{ __('results.student') }}</a></th>
                            <th class="border px-4 py-2 border-gray-200 dark:border-gray-600"><a href="{{ $sortLink('delegation') }}">{{ __('results.delegation') }}</a></th>
                            @foreach ($scoredSections as $s)
                                <th class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $s['title'] }}</th>
                            @endforeach
                            <th class="border px-4 py-2 border-gray-200 dark:border-gray-600"><a href="{{ $sortLink('total') }}">{{ __('results.total') }}</a></th>
                            <th class="border px-4 py-2 border-gray-200 dark:border-gray-600"><a href="{{ $sortLink('percent') }}">%</a> <x-help key="results.percent" /></th>
                            @if ($board['medals']['enabled'])
                                <th class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ __('results.medal') }} <x-help key="results.medal_column" /></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($board['rows'] as $r)
                            <tr data-student="{{ $r['serial'] }}">
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600" data-rank>{{ $r['rank'] }}</td>
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $r['name'] }} <span class="text-xs text-gray-500 dark:text-gray-400">{{ $r['serial'] }}</span></td>
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $r['delegation'] }}</td>
                                @foreach ($scoredSections as $s)
                                    @php $cell = $r['sections'][$s['id']]; @endphp
                                    <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">
                                        @if ($cell['shown'])
                                            {{ $fmt($cell['marks']) }}
                                        @else
                                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('results.provisional_2') }}</span>
                                        @endif
                                        @if ($cell['shown'] && $cell['state'] !== 'moderated')
                                            <span class="text-xs text-amber-700 dark:text-amber-400">({{ __('results.state_'.$cell['state']) }})</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600" data-total>{{ $fmt($r['total']) }}</td>
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $r['percent'] === null ? '' : $fmt($r['percent']) }}</td>
                                @if ($board['medals']['enabled'])
                                    <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $r['medal'] ? __('results.medal_'.str_replace(' ', '_', $r['medal'])) : '' }}</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ 5 + $scoredSections->count() }}"><x-empty-state>{{ __('results.no_students_to_show') }}</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($board['medals']['enabled'])
                <p class="text-sm text-gray-600 dark:text-gray-300" data-medal-cutoffs>{{ __('results.medal_cutoffs', ['gold' => $board['medals']['cutoffs']['gold'], 'silver' => $board['medals']['cutoffs']['silver'], 'bronze' => $board['medals']['cutoffs']['bronze'], 'ranked' => $board['ranked']]) }}</p>
            @endif

            <div class="bg-white shadow-sm sm:rounded-lg p-4 overflow-x-auto dark:bg-gray-800 dark:text-gray-200 scroll-cue">
                <h3 class="font-semibold mb-2">{{ __('results.delegations') }} <x-help key="results.summary" /></h3>
                <table class="table-auto w-full" data-results-summary>
                    <thead><tr><th class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ __('results.delegation') }}</th><th class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ __('results.students') }}</th><th class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ __('results.with_marks') }}</th><th class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ __('results.average') }}</th><th class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ __('results.best') }}</th></tr></thead>
                    <tbody>
                        @foreach ($board['summary'] as $d)
                            <tr>
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $d['delegation'] }}</td>
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $d['students'] }}</td>
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $d['ranked'] }}</td>
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $fmt($d['average']) }}</td>
                                <td class="border px-4 py-2 border-gray-200 dark:border-gray-600">{{ $fmt($d['best']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($board['host'])
                <div class="bg-white shadow-sm sm:rounded-lg p-4 space-y-4 dark:bg-gray-800 dark:text-gray-200">
                    @if (! $board['published'])
                        <form method="POST" action="{{ route('results.publish') }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @if (count($pending))
                                <span class="text-sm text-amber-700 dark:text-amber-400">{{ __('results.pairs_not_moderated', ['count' => count($pending)]) }}</span>
                                <input type="text" name="reason" maxlength="250" placeholder="{{ __('results.override_reason') }}" class="form-input">
                            @endif
                            <x-button variant="success" type="submit">{{ __('results.publish_results') }}</x-button> <x-help key="results.publish" />
                        </form>
                    @else
                        <form method="POST" action="{{ route('results.unpublish') }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="text" name="reason" required minlength="3" maxlength="250" placeholder="{{ __('results.reason') }}" class="form-input">
                            <x-button variant="danger" type="submit">{{ __('results.unpublish') }}</x-button> <x-help key="results.unpublish" />
                        </form>
                    @endif

                    <form method="POST" action="{{ route('results.medals') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        <label class="flex items-center gap-1"><input type="checkbox" name="enabled" value="1" @checked($board['medals']['rules']['enabled'])> {{ __('results.medals') }} <x-help key="results.medals" /></label>
                        @foreach (['gold', 'silver', 'bronze'] as $tier)
                            <label>{{ ucfirst(__('results.medal_'.$tier)) }} %<input type="number" step="0.1" min="0" max="100" name="{{ $tier }}" value="{{ $board['medals']['rules'][$tier] }}" class="form-input w-24"></label>
                        @endforeach
                        <label class="flex items-center gap-1"><input type="checkbox" name="honourable_mention" value="1" @checked($board['medals']['rules']['honourable_mention'])> {{ __('results.honourable_mention') }}</label>
                        <button type="submit" class="btn btn-primary">{{ __('results.save_medal_rules') }}</button>
                    </form>

                    @if ($events->isNotEmpty())
                        <div>
                            <h3 class="font-semibold">{{ __('results.history') }} <x-help key="results.history" /></h3>
                            <ul class="text-sm text-gray-700 dark:text-gray-300">
                                @foreach ($events as $e)
                                    <li>{{ __($e->action === 'results.publish' ? 'results.history_published' : 'results.history_unpublished', ['time' => $e->created_at, 'actor' => $e->actor_name ?? __('common.a_removed_user')]) }}@if ($e->reason) ({{ $e->reason }})@endif</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
