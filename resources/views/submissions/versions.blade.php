<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('submissions.versions_of', ['student' => $student->serialNo, 'section' => $section->title])" :back="route('submissions.index')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-card>
                @if ($versions->isEmpty())
                    <x-empty-state>{{ __('common.no_submissions_yet') }}</x-empty-state>
                @else
                    <x-table-wrap>
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                @foreach (['version', 'uploaded', 'by', 'pages', 'size', 'actions'] as $column)
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">{{ __('submissions.col_'.$column) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($versions as $version)
                                <tr>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $version->version }}@if ($version->id === $newestId) <span class="text-xs font-semibold text-green-700 dark:text-green-400">{{ __('submissions.current') }}</span>@endif</td>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $version->created_at->format('Y-m-d H:i') }}</td>
                                    <td class="px-4 py-3">{{ $version->uploader?->name ?? '-' }}</td>
                                    <td class="px-4 py-3">{{ $version->pages }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $version->size === null ? '-' : number_format($version->size / 1024, 1).' KB' }}</td>
                                    <td class="px-4 py-3">
                                        <x-button :href="route('submissions.download', $version->id)">{{ __('common.download_pdf') }}</x-button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-table-wrap>
                @endif
            </x-card>
        </div>
    </div>
</x-app-layout>
