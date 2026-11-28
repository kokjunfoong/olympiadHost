<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('moderation.sections')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm overflow-hidden sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                <div class="overflow-x-auto">
<table class="table-auto w-full">
                    <thead>
                        <tr>
                            <th class="px-4 py-2">{{ __('moderation.section_title') }}</th>
                            <th class="px-4 py-2">{{ __('moderation.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sections as $section)
                            <tr>
                                <td class="border px-4 py-2">{{ $section->title }}</td>
                                <td class="border px-4 py-2">
                                    <a href="{{ route('moderation.show', ['delegation_id' => $delegation->id, 'section_id' => $section->id]) }}" class="btn btn-primary">{{ __('moderation.view') }}</a> <x-help key="moderation.sections" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="2"><x-empty-state>{{ __('common.no_sections_found') }}</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
</div>
            </div>
        </div>
    </div>
</x-app-layout>
