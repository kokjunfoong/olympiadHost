<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('common.unauthorized_access') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-center">
                    <h1 class="text-2xl font-bold text-red-500">{{ __('common.you_are_not_authorized_to') }}</h1>
                    <p class="mt-4 text-gray-600">{{ __('common.please_return_to_the_dashboard') }}</p>

                    <a href="{{ route('dashboard') }}" class="inline-block mt-6 px-6 py-3 bg-blue-500 text-white rounded-md hover:bg-blue-600">
                        {{ __('common.return_to_dashboard') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
