<!-- resources/views/polls/create.blade.php -->

<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('voting.manage_poll')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">


            <livewire:UpdatePoll :poll="$poll" />

        </div>
    </div>
    </div>
    </div>
</x-app-layout>
