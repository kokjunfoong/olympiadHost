<!-- resources/views/polls/create.blade.php -->

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('voting.manage_poll') }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">


            <livewire:UpdatePoll :poll="$poll" />

        </div>
    </div>
    </div>
    </div>
</x-app-layout>
