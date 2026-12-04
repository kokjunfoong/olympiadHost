<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('translation.glossary_heading')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-gray-900 dark:text-gray-100">
            <h2 class="mb-2 text-center text-4xl font-semibold text-gray-800 dark:text-gray-200">{{ __('translation.glossary_heading') }}</h2>
            <p class="mb-6 text-center text-gray-600 dark:text-gray-300">{{ __('translation.glossary_intro') }}</p>

            @if ($languages->isEmpty())
                <x-empty-state>{{ __('translation.glossary_no_languages') }}</x-empty-state>
            @else
                <form method="GET" action="{{ route('glossary.index') }}" class="mb-6 flex flex-wrap items-end gap-3">
                    <div>
                        <label for="glossary-language" class="block text-sm font-medium">{{ __('translation.language') }}</label>
                        <select id="glossary-language" name="language" class="mt-1 rounded border p-2 dark:bg-gray-700 dark:text-white">
                            @foreach ($languages as $lang)
                                <option value="{{ $lang }}" @selected($lang === $language)>{{ \App\Support\ProvisionLanguages::display($lang) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-button type="submit">{{ __('translation.glossary_open') }}</x-button>
                    <a class="inline-flex items-center rounded-md bg-white px-4 py-2 text-sm font-semibold text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-500" href="{{ route('glossary.export', ['language' => $language]) }}">{{ __('translation.glossary_export') }}</a>
                    <x-help key="translation.glossary_export" />
                </form>

                @if ($errors->any())
                    <div class="mb-4 rounded border border-red-400 bg-red-50 px-4 py-3 text-red-800 dark:border-red-700 dark:bg-red-950 dark:text-red-200" role="alert">
                        <ul class="list-disc ps-5">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="mb-6 overflow-hidden bg-white shadow-sm sm:rounded-lg dark:bg-gray-800">
                    <div class="border-b border-gray-200 p-6 dark:border-gray-700">
                        <x-table-wrap>
                            <thead class="bg-gray-50 dark:bg-gray-700">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('translation.glossary_english_term') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('translation.glossary_translated_term') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('translation.glossary_note') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('translation.glossary_scope') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('translation.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse ($terms as $term)
                                    @php
                                        $canEditRow = $term->delegation_id === null
                                            ? $canSite
                                            : $delegations->contains(fn ($delegation) => (int) $delegation->id === (int) $term->delegation_id);
                                        $updateAction = $term->delegation_id === null
                                            ? route('glossary.site.update', $term)
                                            : route('glossary.update', [$term->delegation_id, $term]);
                                        $deleteAction = $term->delegation_id === null
                                            ? route('glossary.site.destroy', $term)
                                            : route('glossary.destroy', [$term->delegation_id, $term]);
                                    @endphp
                                    @if ((int) $editId === (int) $term->id && $canEditRow)
                                        <tr>
                                            <td colspan="5" class="px-4 py-4">
                                                <form method="POST" action="{{ $updateAction }}" class="grid gap-3 sm:grid-cols-2">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="language" value="{{ $language }}">
                                                    <div>
                                                        <label class="block text-sm font-medium" for="edit-english-{{ $term->id }}">{{ __('translation.glossary_english_term') }}</label>
                                                        <input id="edit-english-{{ $term->id }}" name="english_term" required maxlength="255" value="{{ old('english_term', $term->english_term) }}" class="mt-1 w-full rounded border p-2 dark:bg-gray-700">
                                                    </div>
                                                    <div>
                                                        <label class="block text-sm font-medium" for="edit-translated-{{ $term->id }}">{{ __('translation.glossary_translated_term') }}</label>
                                                        <input id="edit-translated-{{ $term->id }}" name="translated_term" required maxlength="255" value="{{ old('translated_term', $term->translated_term) }}" class="mt-1 w-full rounded border p-2 dark:bg-gray-700">
                                                    </div>
                                                    <div class="sm:col-span-2">
                                                        <label class="block text-sm font-medium" for="edit-note-{{ $term->id }}">{{ __('translation.glossary_note_optional') }}</label>
                                                        <input id="edit-note-{{ $term->id }}" name="note" maxlength="2000" value="{{ old('note', $term->note) }}" class="mt-1 w-full rounded border p-2 dark:bg-gray-700">
                                                    </div>
                                                    <div>
                                                        <x-button variant="success" type="submit">{{ __('translation.glossary_save') }}</x-button>
                                                    </div>
                                                </form>
                                            </td>
                                        </tr>
                                    @else
                                        <tr>
                                            <td class="px-4 py-3">{{ $term->english_term }}</td>
                                            <td class="px-4 py-3">{{ $term->translated_term }}</td>
                                            <td class="px-4 py-3">{{ $term->note }}</td>
                                            <td class="px-4 py-3">{{ $term->delegation_id === null ? __('translation.glossary_site_wide') : $term->delegation?->label }}</td>
                                            <td class="px-4 py-3 whitespace-nowrap">
                                                @if ($canEditRow)
                                                    <a class="font-semibold text-indigo-700 hover:underline dark:text-indigo-300" href="{{ route('glossary.index', ['language' => $language, 'edit' => $term->id, 'page' => $terms->currentPage()]) }}">{{ __('translation.glossary_edit') }}</a>
                                                    <form method="POST" action="{{ $deleteAction }}" class="inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="ml-3 font-semibold text-red-700 hover:underline dark:text-red-300">{{ __('translation.glossary_delete') }}</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr>
                                        <td colspan="5"><x-empty-state>{{ __('translation.glossary_empty') }}</x-empty-state></td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </x-table-wrap>
                        <div class="mt-4">{{ $terms->links() }}</div>
                    </div>
                </div>

                @if ($canSite)
                    <details class="mb-4 rounded border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800" @if ($delegations->isEmpty()) open @endif>
                        <summary class="cursor-pointer font-semibold">{{ __('translation.glossary_add_site') }} <x-help key="translation.glossary_site" /></summary>
                        @include('glossary.form', ['action' => route('glossary.site.store'), 'importAction' => route('glossary.site.import'), 'prefix' => 'site'])
                    </details>
                @endif
                @foreach ($delegations as $delegation)
                    <details class="mb-4 rounded border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800" @if (! $canSite && $delegations->count() === 1) open @endif>
                        <summary class="cursor-pointer font-semibold">{{ __('translation.glossary_add_for', ['delegation' => $delegation->label]) }} <x-help key="translation.glossary_delegation" /></summary>
                        @include('glossary.form', ['action' => route('glossary.store', $delegation), 'importAction' => route('glossary.import', $delegation), 'prefix' => 'd'.$delegation->id])
                    </details>
                @endforeach
            @endif
        </div>
    </div>
</x-app-layout>
