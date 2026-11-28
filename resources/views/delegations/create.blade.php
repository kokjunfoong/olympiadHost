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
                            class="form-control rounded-md shadow-sm mt-1 w-full" value="{{ old('name') }}" required
                            autofocus />
                    </div>

                    <div class="mb-4">
                        <label for="tag" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.tag') }}</label> <x-help key="delegations.tag" />
                        <input type="text" name="tag" id="tag"
                            class="form-control rounded-md shadow-sm mt-1 w-full" value="{{ old('tag') }}"
                            maxlength="3" required />
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.maximum_3_characters') }}</p>
                    </div>

                    <div class="mb-4">
                        <label for="number" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('admin.number_optional') }}</label> <x-help key="delegations.number" />
                        <input type="number" name="number" id="number" min="1"
                            class="form-control rounded-md shadow-sm mt-1 w-full" value="{{ old('number') }}" />
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.makes_the_code_tag_number') }}</p>
                        @error('number') <p class="text-xs text-red-500">{{ $message }}</p> @enderror
                    </div>

                    <button type="submit" class="btn btn-primary">
                        {{ __('admin.create_delegation') }}
                    </button>

                    @if ($errors->any())
                        <div class="mt-4">
                            <ul class="list-disc list-inside text-red-500">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
