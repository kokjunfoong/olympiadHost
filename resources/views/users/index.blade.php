<!-- resources/views/users/index.blade.php -->
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('admin.manage_users')" :back="route('dashboard')" />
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
                                    {{ __('admin.name') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('admin.username') }}</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('admin.recovery_email') }} <x-help key="users.recovery_email" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('admin.delegation') }} <x-help key="users.team" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                    {{ __('admin.role') }} <x-help key="users.role" /></th>
                                <!-- New Column Headers -->
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                </th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider dark:text-gray-400">
                                </th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200 dark:bg-gray-800 dark:divide-gray-700 dark:text-gray-200">
                            @foreach ($users as $user)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $user->id }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $user->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap"><code>{{ $user->username }}</code></td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ \App\Support\RecoveryEmail::mask($user->recovery_email) ?? '-' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $user->team }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $user->role?->name ?? '-' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <a href="{{ route('users.grants', $user) }}" class="text-blue-600 hover:text-blue-900 dark:text-blue-400">{{ __('admin.grants') }}</a> <x-help key="users.grants" />
                                    </td>
                                    <!-- Delete Button -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <form action="{{ route('users.destroy', $user->id) }}" method="POST" data-confirm="{{ __('admin.confirm_delete_user') }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-button variant="danger" type="submit">
                                                {{ __('admin.delete') }}
                                            </x-button> <x-help key="users.delete_user" />
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="mt-6">
                        <x-button variant="success" href="{{ route('users.create') }}">{{ __('admin.create_new_user') }}</x-button> <x-help key="users.create_user" />
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
