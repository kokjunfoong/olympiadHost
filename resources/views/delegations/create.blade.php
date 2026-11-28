<!-- resources/views/delegations/create.blade.php -->
<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('admin.create_new_delegation')" :back="route('delegations.index')" />
    </x-slot>

    <div class="py-12">
        <div class="container mx-auto">
            <div class="max-w-7xl mx-auto bg-white shadow-sm sm:rounded-lg p-6 dark:bg-gray-800 dark:text-gray-200">
                <form action="{{ route('delegations.store') }}" method="POST">
                    @csrf

                    <div class="mb-4">
                        <label for="name" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.name') }}</label>
                        <input type="text" name="name" id="name"
                            class="form-control rounded-md shadow-sm mt-1 w-full @error('name') border-red-500 @enderror" value="{{ old('name') }}" required
                            autofocus />
                        @error('name')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                    </div>

                    <div class="mb-4">
                        <label for="tag" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.tag') }}</label> <x-help key="delegations.tag" />
                        <input type="text" name="tag" id="tag"
                            class="form-control rounded-md shadow-sm mt-1 w-full @error('tag') border-red-500 @enderror" value="{{ old('tag') }}"
                            maxlength="3" required />
                        @error('tag')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.maximum_3_characters') }}</p>
                    </div>

                    <div class="mb-4">
                        <label for="number" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.number_optional') }}</label> <x-help key="delegations.number" />
                        <input type="number" name="number" id="number" min="1"
                            class="form-control rounded-md shadow-sm mt-1 w-full @error('number') border-red-500 @enderror" value="{{ old('number') }}" />
                        @error('number')<p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.makes_the_code_tag_number') }}</p>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        {{ __('admin.create_delegation') }}
                    </button>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
