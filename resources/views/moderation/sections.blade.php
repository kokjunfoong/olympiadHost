<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl text-gray-800 leading-tight">
            {{ __('moderation.sections') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm overflow-hidden sm:rounded-lg">
                <table class="table-auto w-full">
                    <thead>
                        <tr>
                            <th class="px-4 py-2">{{ __('moderation.section_title') }}</th>
                            <th class="px-4 py-2">{{ __('moderation.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sections as $section)
                            <tr>
                                <td class="border px-4 py-2">{{ $section->title }}</td>
                                <td class="border px-4 py-2">
                                    <a href="{{ route('moderation.show', ['delegation_id' => $delegation->id, 'section_id' => $section->id]) }}" class="btn btn-primary">{{ __('moderation.view') }}</a> <x-help key="moderation.sections" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
