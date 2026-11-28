<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl leading-tight">
            {{ __('comments.categorized_comments') }}
        </h2>
    </x-slot>

    <div class="container mx-auto mt-6">
        @if (session('error'))
            <div class="bg-red-500 text-white p-4 rounded mb-4">
                {{ session('error') }}
            </div>
        @endif

        <!-- Display the categorized content -->
        <div class="bg-white p-6 rounded shadow-md">
            <h3 class="text-xl font-semibold mb-4">{{ __('comments.summary_of_comments') }}</h3>

            <!-- Display the entire content passed from the controller -->
            <div class="whitespace-pre-wrap">
                {!! nl2br(e($content)) !!}
            </div>
        </div>
    </div>
</x-app-layout>
