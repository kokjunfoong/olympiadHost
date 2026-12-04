<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('moderation.marking_tab')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm overflow-hidden sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                <div class="overflow-x-auto">
<table class="table-auto w-full">
                    <thead>
                        <tr>
                            <th class="px-4 py-2">{{ __('moderation.delegation') }} <x-help key="moderation.delegation_list" /></th>
                            <th class="px-4 py-2">{{ __('moderation.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($delegations->filter(fn ($d) => Auth::user()->can('view-sheets', $d->id)) as $delegation)
                                <tr>
                                    <td class="border px-4 py-2">{{ $delegation->label }}</td>
                                    <td class="border px-4 py-2">
                                        <a href="{{ route('moderation.sections', $delegation->id) }}"
                                            class="btn btn-primary">{{ __('moderation.view') }}</a>
                                    </td>
                                </tr>
                        @empty
                            <tr><td colspan="2"><x-empty-state>{{ __('moderation.no_delegations_available_for_moderat') }}</x-empty-state></td></tr>
                        @endforelse
                    </tbody>
                </table>
</div>
            </div>
        </div>
    </div>
</x-app-layout>
