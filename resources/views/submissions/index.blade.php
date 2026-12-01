<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.submissions')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-card>
                @if ($submissions->isEmpty())
                    <x-empty-state>{{ __('common.no_submissions_yet') }}</x-empty-state>
                @else
                    <x-table-wrap>
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                @foreach (['exam', 'delegation', 'serial_number', 'uploaded', 'by', 'actions'] as $column)
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">{{ __('common.'.$column) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            @foreach ($submissions as $submission)
                                <tr>
                                    <td class="px-4 py-3">{{ $submission->section->title }}</td>
                                    <td class="px-4 py-3">{{ $submission->student->delegation->label }}</td>
                                    <td class="px-4 py-3">{{ $submission->student->serialNo }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $submission->created_at->format('Y-m-d H:i') }}@unless ($submission->isCurrent()) <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('common.replaced') }}</span>@endunless</td>
                                    <td class="px-4 py-3">{{ $submission->uploader?->name ?? '-' }}</td>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <x-button :href="route('submissions.download', $submission->id)">{{ __('common.download_pdf') }}</x-button> <x-help key="submissions.download" />
                                            <x-button :href="route('submissions.versions', $submission->id)" variant="secondary">{{ __('submissions.versions') }}</x-button>
                                            @can('manage-exam')
                                                <form action="{{ route('submissions.destroy', $submission->id) }}" method="POST" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-button type="submit" variant="danger">{{ __('common.delete') }}</x-button> <x-help key="submissions.delete" />
                                                </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-table-wrap>
                @endif
            </x-card>

            <div>
                <x-button :href="route('submissions.upload')" variant="success">{{ __('common.upload_exam_paper') }}</x-button> <x-help key="submissions.upload" />
            </div>
        </div>
    </div>
</x-app-layout>
