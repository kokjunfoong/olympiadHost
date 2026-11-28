<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            @if ($mine) {{ __('audit.trail_of_your_delegation') }} <x-help key="audit.mine" /> @else {{ __('audit.trail') }} <x-help key="audit.index" /> @endif
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <form method="GET" action="{{ route($mine ? 'audit.mine' : 'audit.index') }}" class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-end gap-4 text-sm dark:bg-gray-800 dark:text-gray-200">
                @unless ($mine)
                    <label>{{ __('audit.actor_id') }} <x-help key="audit.filter_actor" /><input type="number" min="1" name="actor" value="{{ $filters['actor'] ?? '' }}" class="form-input w-24 block"></label>
                @endunless
                <label>{{ __('audit.action') }} <x-help key="audit.filter_action" />
                    <input type="text" name="action" value="{{ $filters['action'] ?? '' }}" list="audit-actions" maxlength="60" class="form-input block">
                    <datalist id="audit-actions">@foreach ($actions as $a)<option value="{{ $a }}">@endforeach</datalist>
                </label>
                <label>{{ __('audit.delegation') }}
                    <select name="delegation" class="form-select block">
                        <option value="">{{ $mine ? __('audit.all_of_mine') : __('audit.all') }}</option>
                        @foreach ($delegations as $d)
                            <option value="{{ $d->id }}" @selected((string) ($filters['delegation'] ?? '') === (string) $d->id)>{{ $d->code }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('audit.from') }}<input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-input block"></label>
                <label>{{ __('audit.to') }}<input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-input block"></label>
                <button type="submit" class="btn btn-primary">{{ __('audit.filter') }}</button>
            </form>

            <div class="bg-white shadow-sm sm:rounded-lg p-6 overflow-x-auto dark:bg-gray-800 dark:text-gray-200">
                <table class="block min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700 sm:table">
                    <thead class="hidden sm:table-header-group"><tr class="text-left text-xs uppercase text-gray-500 dark:text-gray-400">
                        <th class="px-3 py-2">{{ __('audit.when') }}</th><th class="px-3 py-2">{{ __('audit.who') }}</th><th class="px-3 py-2">{{ __('audit.action') }}</th>
                        <th class="px-3 py-2">{{ __('audit.subject') }}</th><th class="px-3 py-2">{{ __('audit.delegation') }}</th>
                        <th class="px-3 py-2">{{ __('audit.change') }}</th><th class="px-3 py-2">{{ __('audit.reason') }}</th>
                        @unless ($mine)<th class="px-3 py-2">{{ __('audit.ip') }}</th>@endunless
                    </tr></thead>
                    <tbody class="block sm:table-row-group">
                        @forelse ($events as $e)
                            <tr class="block border-b border-gray-200 py-2 align-top dark:border-gray-700 sm:table-row sm:border-0 sm:py-0">
                                <td data-label="{{ __('audit.when') }}" class="block sm:table-cell px-3 py-1 sm:py-2 whitespace-nowrap before:content-[attr(data-label)] before:block before:text-xs before:uppercase before:text-gray-500 dark:before:text-gray-400 sm:before:hidden">{{ $e->created_at }}</td>
                                <td data-label="{{ __('audit.who') }}" class="block sm:table-cell px-3 py-1 sm:py-2 before:content-[attr(data-label)] before:block before:text-xs before:uppercase before:text-gray-500 dark:before:text-gray-400 sm:before:hidden">{{ $e->actor_name ?? 'system' }}@if ($e->actor_id && ! $mine) <span class="text-xs text-gray-500 dark:text-gray-400">#{{ $e->actor_id }}</span>@endif</td>
                                <td data-label="{{ __('audit.action') }}" class="block sm:table-cell px-3 py-1 sm:py-2 before:content-[attr(data-label)] before:block before:text-xs before:uppercase before:text-gray-500 dark:before:text-gray-400 sm:before:hidden">{{ $e->action }}</td>
                                <td data-label="{{ __('audit.subject') }}" class="block sm:table-cell px-3 py-1 sm:py-2 before:content-[attr(data-label)] before:block before:text-xs before:uppercase before:text-gray-500 dark:before:text-gray-400 sm:before:hidden">{{ $e->subject_type }}{{ $e->subject_id !== null ? ' '.$e->subject_id : '' }}</td>
                                <td data-label="{{ __('audit.delegation') }}" class="block sm:table-cell px-3 py-1 sm:py-2 before:content-[attr(data-label)] before:block before:text-xs before:uppercase before:text-gray-500 dark:before:text-gray-400 sm:before:hidden">{{ $e->delegation?->code ?? '-' }}</td>
                                <td data-label="{{ __('audit.change') }}" class="block sm:table-cell px-3 py-1 sm:py-2 sm:min-w-[16rem] before:content-[attr(data-label)] before:block before:text-xs before:uppercase before:text-gray-500 dark:before:text-gray-400 sm:before:hidden">@if ($e->before || $e->after)<x-diff :html="false" :context="1" :old="$e->before ? json_encode($e->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''" :new="$e->after ? json_encode($e->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''" />@else-@endif</td>
                                <td data-label="{{ __('audit.reason') }}" class="block sm:table-cell px-3 py-1 sm:py-2 before:content-[attr(data-label)] before:block before:text-xs before:uppercase before:text-gray-500 dark:before:text-gray-400 sm:before:hidden">{{ $e->reason }}</td>
                                @unless ($mine)<td data-label="{{ __('audit.ip') }}" class="block sm:table-cell px-3 py-1 sm:py-2 before:content-[attr(data-label)] before:block before:text-xs before:uppercase before:text-gray-500 dark:before:text-gray-400 sm:before:hidden">{{ $e->ip }}</td>@endunless
                            </tr>
                        @empty
                            <tr><td class="px-3 py-4 text-gray-500 dark:text-gray-400" colspan="8">{{ __('audit.no_events_match') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-4">{{ $events->links() }}</div>
            </div>
        </div>
    </div>
</x-app-layout>
