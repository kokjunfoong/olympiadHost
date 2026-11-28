<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.heading_grants_for', ['name' => $user->name])" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto bg-white shadow-sm sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
            @if (session('success'))
                <div class="mb-4 text-green-700 dark:text-green-300">{{ session('success') }}</div>
            @endif

            <div class="overflow-x-auto">
<table class="min-w-full divide-y divide-gray-200 mb-6 dark:divide-gray-700">
                <thead>
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase dark:text-gray-400">{{ __('admin.role_permission') }}</th>
                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase dark:text-gray-400">{{ __('admin.delegation') }}</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($grants as $grant)
                        <tr>
                            <td class="px-4 py-2">{{ $grant->kind === 'role' ? \App\Support\Permissions::label($grant->name) : $grant->name }}@if ($grant->kind === 'permission') (permission) <x-help key="users.permission_grant" />@endif</td>
                            <td class="px-4 py-2">{{ $grant->team_id == \App\Support\Permissions::GLOBAL_TEAM ? __('admin.all_delegations') : ($delegations[$grant->team_id]->code ?? '#' . $grant->team_id) }}</td>
                            <td class="px-4 py-2">
                                @if ($grant->kind === 'role')
                                    <form action="{{ route('users.grants.destroy', $user) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="role" value="{{ $grant->name }}">
                                        <input type="hidden" name="team_id" value="{{ $grant->team_id }}">
                                        <button type="submit" class="text-red-700 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300">{{ __('admin.remove') }}</button> <x-help key="users.remove_grant" />
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-empty-state>{{ __('admin.no_grants_this_user_can') }}</x-empty-state></td></tr>
                    @endforelse
                </tbody>
            </table>
</div>

            <form action="{{ route('users.grants.store', $user) }}" method="POST" class="flex flex-col gap-4 sm:flex-row sm:items-end">
                @csrf
                <div class="w-full sm:w-auto">
                    <label for="role" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.role') }}</label> <x-help key="users.grants_role" />
                    <select name="role" id="role" class="form-select w-full rounded-md shadow-sm sm:w-auto @error('role') border-red-500 @enderror">
                        @foreach ($bundles as $name => $perms)
                            <option value="{{ $name }}">{{ \App\Support\Permissions::label($name) }} ({{ implode(', ', $perms) }})</option>
                        @endforeach
                    </select>
                    @error('role')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                </div>
                <div class="w-full sm:w-auto">
                    <label for="delegation_id" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.delegation') }}</label> <x-help key="users.grants_delegation" />
                    <select name="delegation_id" id="delegation_id" class="form-select w-full rounded-md shadow-sm sm:w-auto @error('delegation_id') border-red-500 @enderror">
                        <option value="">{{ __('admin.all_delegations') }}</option>
                        @foreach ($delegations as $delegation)
                            <option value="{{ $delegation->id }}">{{ $delegation->code }} ({{ $delegation->name }})</option>
                        @endforeach
                    </select>
                    @error('delegation_id')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                </div>
                <x-button variant="primary" type="submit">{{ __('admin.add_grant') }}</x-button> <x-help key="users.add_grant" />
            </form>
        </div>
    </div>
</x-app-layout>
