<!-- resources/views/users/create.blade.php -->
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('admin.create_new_user')" :back="route('users.index')" />
    </x-slot>

    <div class="py-12">
        <div class="container mx-auto">
            <div class="max-w-7xl mx-auto bg-white shadow-sm sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                <form action="{{ route('users.store') }}" method="POST">
                    @csrf

                    <div class="mb-4">
                        <label for="name" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.name') }}</label>
                        <input type="text" name="name" id="name"
                            class="form-control rounded-md shadow-sm mt-1 w-full @error('name') border-red-500 @enderror" value="{{ old('name') }}" required
                            autofocus />
                        @error('name')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>

                    <div class="mb-4">
                        <label for="email" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.email') }}</label>
                        <input type="email" name="email" id="email"
                            class="form-control rounded-md shadow-sm mt-1 w-full @error('email') border-red-500 @enderror" value="{{ old('email') }}"
                            required />
                        @error('email')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>
                    <div class="mb-4">
                        <label for="username" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.username_optional') }}</label>
                        <input type="text" name="username" id="username" maxlength="50" autocapitalize="none" spellcheck="false"
                            class="form-control rounded-md shadow-sm mt-1 w-full @error('username') border-red-500 @enderror" value="{{ old('username') }}"
                            placeholder="{{ __('admin.username_placeholder') }}" />
                        @error('username')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('admin.username_hint') }}</p>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.password') }}</label> <x-help key="users.password" />
                        <input type="password" name="password" id="password"
                            class="form-control rounded-md shadow-sm mt-1 w-full @error('password') border-red-500 @enderror" required />
                        @error('password')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>

                    <div class="mb-4">
                        <label for="team" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.delegation') }}</label> <x-help key="users.delegation_field" />
                        <input type="text" name="team" id="team"
                            class="form-control rounded-md shadow-sm mt-1 w-full @error('team') border-red-500 @enderror" value="{{ old('team') }}"
                            required />
                        @error('team')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>

                    <div class="mb-4">
                        <label for="role_id" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.role') }}</label> <x-help key="users.role_field" />
                        <select name="role_id" id="role_id" class="form-select rounded-md shadow-sm mt-1 w-full @error('role_id') border-red-500 @enderror">
                            <option value="2">{{ __('admin.admin') }}</option>
                            <option value="3">{{ __('admin.leader') }}</option>
                            <option value="4">{{ __('admin.examiner') }}</option>
                            <option value="">{{ __('admin.none_assign_per_delegation_grants') }}</option>
                        </select>
                        @error('role_id')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>

                    <button type="submit" class="btn btn-primary">
                        {{ __('admin.create_user') }}
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
