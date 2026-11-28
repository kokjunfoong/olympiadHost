<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('common.unauthorized_access')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg dark:bg-gray-800 dark:text-gray-200">
                <div class="p-6 text-center">
                    <h1 class="text-2xl font-bold text-red-500">{{ __('common.you_are_not_authorized_to') }}</h1>
                    <p class="mt-4 text-gray-600 dark:text-gray-300">{{ __('common.please_return_to_the_dashboard') }}</p>

                    <x-button variant="primary" class="inline-block mt-6" href="{{ route('dashboard') }}">
                        {{ __('common.return_to_dashboard') }}
                    </x-button>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
