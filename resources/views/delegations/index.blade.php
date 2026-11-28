<!-- resources/views/users/index.blade.php -->
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('admin.manage_delegations')" :back="route('dashboard')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                <div class="p-6 bg-white border-b border-gray-200 overflow-x-auto dark:bg-gray-800 dark:border-gray-700 dark:text-gray-200">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-700">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('admin.id') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('admin.delegation') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('admin.code') }} <x-help key="delegations.code" /></th>
                                <!-- New Column Headers -->
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200 dark:bg-gray-800 dark:divide-gray-700 dark:text-gray-200">
                            @forelse ($delegations as $delegation)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $delegation->id }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $delegation->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $delegation->code }}</td>

                                    <!-- Delete Button -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <form action="{{ route('delegations.destroy', $delegation->id) }}" method="POST" data-confirm="{{ __('admin.confirm_delete_delegation') }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-button variant="danger" type="submit">
                                                {{ __('admin.delete') }}
                                            </x-button> <x-help key="delegations.delete" />
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4"><x-empty-state>{{ __('admin.no_delegations_yet') }}</x-empty-state></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div class="mt-6">
                        <x-button variant="success" href="{{ route('delegations.create') }}">{{ __('admin.create_new_delegation') }}</x-button> <x-help key="delegations.create" />
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
