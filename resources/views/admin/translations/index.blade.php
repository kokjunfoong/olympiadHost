<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('localization.title') }}</h2>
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

            <form method="GET" action="{{ route('ui-translations.index') }}" class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 flex flex-wrap items-end gap-4 text-sm text-gray-700 dark:text-gray-200">
                <label>{{ __('localization.language') }}
                    <select name="locale" class="form-select block">
                        @foreach ($locales as $code => $name)
                            <option value="{{ $code }}" @selected($code === $locale)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('localization.search') }}
                    <input type="search" name="q" value="{{ $q }}" maxlength="100" class="form-input block">
                </label>
                <label class="flex items-center gap-2"><input type="checkbox" name="missing" value="1" @checked($missing)> {{ __('localization.missing_only') }}</label>
                <button type="submit" class="btn btn-primary">{{ __('localization.filter') }}</button>
            </form>

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm text-gray-800 dark:text-gray-100">
                    <thead><tr class="text-left text-xs uppercase text-gray-500 dark:text-gray-400">
                        <th class="px-3 py-2">{{ __('localization.key') }}</th>
                        <th class="px-3 py-2">{{ __('localization.english') }}</th>
                        <th class="px-3 py-2">{{ $locales[$locale] }}</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @forelse ($rows as $row)
                            <tr>
                                <td class="px-3 py-2 align-top font-mono text-xs break-all">{{ $row['key'] }}</td>
                                <td class="px-3 py-2 align-top">{{ $row['english'] }}</td>
                                <td class="px-3 py-2 align-top min-w-[18rem]">
                                    <form method="POST" action="{{ route('ui-translations.update') }}" class="flex flex-wrap gap-2 items-start">
                                        @csrf
                                        <input type="hidden" name="locale" value="{{ $locale }}">
                                        <input type="hidden" name="key" value="{{ $row['key'] }}">
                                        <textarea name="value" rows="2" maxlength="4000" lang="{{ str_replace('_', '-', $locale) }}" class="form-input flex-1 min-w-[12rem] text-sm">{{ $row['current'] }}</textarea>
                                        <button type="submit" class="btn btn-primary">{{ __('localization.save') }}</button>
                                    </form>
                                    @if ($row['overridden'])<span class="text-xs text-indigo-600 dark:text-indigo-300">{{ __('localization.edited') }}</span>@endif
                                    @if ($row['missing'])<span class="text-xs text-amber-600 dark:text-amber-300">{{ __('localization.not_translated') }}</span>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-4 text-gray-500">{{ __('localization.no_matches') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $rows->links() }}
        </div>
    </div>
</x-app-layout>
