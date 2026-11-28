<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('localization.title')" />
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('localization.intro') }}</p>

            @if (session('success'))
                <div class="rounded-md bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-100 px-4 py-2 text-sm" role="status">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-100 px-4 py-2 text-sm" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="GET" action="{{ route('ui-translations.index') }}" class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 flex flex-col items-stretch gap-4 text-sm text-gray-700 dark:text-gray-200 sm:flex-row sm:flex-wrap sm:items-end">
                <label>{{ __('localization.language') }}
                    <select name="locale" class="form-select block w-full">
                        @foreach ($locales as $code => $name)
                            <option value="{{ $code }}" @selected($code === $locale)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('localization.search') }}
                    <input type="search" name="q" value="{{ $q }}" maxlength="100" class="form-input block w-full">
                </label>
                <label class="flex items-center gap-2"><input type="checkbox" name="missing" value="1" @checked($missing)> {{ __('localization.missing_only') }}</label>
                <button type="submit" class="btn btn-primary">{{ __('localization.filter') }}</button>
            </form>

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 overflow-x-auto dark:text-gray-200">
                <table class="block min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm text-gray-800 dark:text-gray-100 sm:table">
                    <thead class="hidden sm:table-header-group"><tr class="text-left text-xs uppercase text-gray-500 dark:text-gray-400">
                        <th class="px-3 py-2">{{ __('localization.key') }}</th>
                        <th class="px-3 py-2">{{ __('localization.english') }}</th>
                        <th class="px-3 py-2">{{ $locales[$locale] }}</th>
                    </tr></thead>
                    <tbody class="block sm:table-row-group divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($rows as $row)
                            <tr class="block py-2 sm:table-row sm:py-0">
                                <td class="block px-3 py-1 sm:table-cell sm:py-2 align-top font-mono text-xs break-words [overflow-wrap:anywhere] sm:min-w-[8rem]">{{ $row['key'] }}</td>
                                <td class="block px-3 py-1 sm:table-cell sm:py-2 align-top">{{ $row['english'] }}</td>
                                <td class="block px-3 py-1 sm:table-cell sm:py-2 align-top sm:min-w-[18rem]">
                                    <form method="POST" action="{{ route('ui-translations.update') }}" class="flex flex-col gap-2 items-stretch sm:flex-row sm:items-start">
                                        @csrf
                                        <input type="hidden" name="locale" value="{{ $locale }}">
                                        <input type="hidden" name="key" value="{{ $row['key'] }}">
                                        <textarea name="value" aria-label="{{ $row['key'] }}" rows="2" maxlength="4000" lang="{{ str_replace('_', '-', $locale) }}" class="form-input w-full flex-1 text-sm">{{ $row['current'] }}</textarea>
                                        <button type="submit" class="btn btn-primary">{{ __('localization.save') }}</button>
                                    </form>
                                    @if ($row['overridden'])<span class="text-xs text-indigo-600 dark:text-indigo-300">{{ __('localization.edited') }}</span>@endif
                                    @if ($row['missing'])<span class="text-xs text-amber-700 dark:text-amber-300">{{ __('localization.not_translated') }}</span>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-4 text-gray-500 dark:text-gray-400">{{ __('localization.no_matches') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $rows->links() }}
        </div>
    </div>
</x-app-layout>
