<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl text-gray-800 leading-tight">
            {{ __('moderation.marking_tab') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm overflow-hidden sm:rounded-lg">
                <table class="table-auto w-full">
                    <thead>
                        <tr>
                            <th class="px-4 py-2">{{ __('moderation.delegation') }} <x-help key="moderation.delegation_list" /></th>
                            <th class="px-4 py-2">{{ __('moderation.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($delegations->filter(fn ($d) => Auth::user()->can('view', $d)) as $delegation)
                                <tr>
                                    <td class="border px-4 py-2">{{ $delegation->name }}</td>
                                    <td class="border px-4 py-2">
                                        <a href="{{ route('moderation.sections', $delegation->id) }}"
                                            class="btn btn-primary">{{ __('moderation.view') }}</a>
                                    </td>
                                </tr>
                        @empty
                            <tr>
                                <td colspan="2" class="border px-4 py-2 text-center text-gray-500">{{ __('moderation.no_delegations_available_for_moderat') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
