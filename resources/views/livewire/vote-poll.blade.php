<!-- resources/views/livewire/vote-poll.blade.php -->

<div @if (!$live) wire:poll.{{ $pollSeconds }}s @else
     x-data x-init="setInterval(() => { if (!window.olymLiveConnected()) $wire.$refresh() }, {{ $pollSeconds * 1000 }})" @endif>
    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <label for="title" class="block text-gray-700 text-sm font-bold mb-2">{{ __('voting.title') }}</label>
                <h3>{{ $poll->title }}</h3>
                <label for="description" class="block text-gray-700 text-sm font-bold mb-2">{{ __('voting.description') }}</label>

                <h4>{{ $poll->description }}</h4>
            </div>
        </div>
    </div>
    <h2 class="font-semibold text-gray-800 dark:text-gray-200 text-center">
        {{ __('voting.vote') }}
    </h2>
    <div class="">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 border-b border-gray-200">

                    @if ($delegationId)
                        <p class="mb-3 text-sm text-gray-600">
                            @if ($ownVote)
                                {{ __('voting.your_delegation_voted', ['option' => $ownVote->option->name]) }}@if ($ownVote->user) {{ __('voting.cast_by', ['name' => $ownVote->user->name]) }}@endif.
                            @else
                                {{ __('voting.not_voted_yet') }}
                            @endif
                            <x-help key="voting.delegation_vote" />
                        </p>
                    @endif

                    <table class="w-full min-w-full divide-y divide-gray-200 border-collapse">
                        <thead>
                            <tr class="text-center bg-gray-100">
                                <th class="border">{{ __('voting.option') }}</th>
                                <th class="border">{{ __('voting.delegations') }} <x-help key="voting.votes" /></th>
                                <th class="border">{{ __('voting.action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $pollOpen = $poll->isOpen();
                            @endphp
                            @foreach ($options as $index => $option)
                                <tr class="text-center">
                                    <td class="border">{{ $option->name }}</td>
                                    <td class="border">{{ $option->votes }}</td>
                                    <td class="border">
                                        @if (!$pollOpen)
                                            <span class="text-gray-500">{{ $ownVote?->option_id === $option->id ? 'Your delegation\'s vote' : 'Voting closed' }}</span>
                                        @elseif (Auth::user()->cannot('vote'))
                                            <span class="text-gray-500">{{ __('voting.read_only') }}</span> <x-help key="voting.read_only" />
                                        @elseif (!$delegationId)
                                            <span class="text-gray-500">{{ __('voting.no_delegation_no_vote') }}</span> <x-help key="voting.no_delegation" />
                                        @elseif ($ownVote?->option_id === $option->id)
                                            <form action="{{ route('unvote', $option->id) }}" method="POST">
                                                @csrf
                                                <button type="submit"
                                                    class="bg-red-500 hover:bg-red-600 text-black font-bold py-2 px-4 rounded">
                                                    {{ __('voting.unvote') }}
                                                </button> <x-help key="voting.unvote" />
                                            </form>
                                        @else
                                            <form action="{{ route('vote', $option->id) }}" method="POST">
                                                @csrf
                                                <button type="submit"
                                                    class="bg-blue-500 hover:bg-blue-600 text-black font-bold py-2 px-4 rounded">
                                                    {{ $ownVote ? 'Change vote' : 'Vote' }}
                                                </button> <x-help key="voting.vote" />
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                </div>
            </div>
        </div>
    </div>
</div>
