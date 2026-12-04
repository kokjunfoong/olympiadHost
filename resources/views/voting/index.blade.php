<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('voting.voting')" />
    </x-slot>

    @php($canManage = auth()->user()->isGloballyGranted('manage-polls'))
    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @foreach ([['voting.live_polls', $livePolls], ['voting.draft_polls', $draftPolls], ['voting.closed_polls', $closedPolls]] as [$heading, $polls])
                <x-card>
                    <h3 class="font-semibold text-xl text-gray-800 dark:text-gray-200 mb-4">{{ __($heading) }}</h3>
                    @if ($polls->isEmpty())
                        <x-empty-state>{{ __('voting.no_polls') }}</x-empty-state>
                    @else
                        <x-table-wrap>
                            <thead class="bg-gray-50 dark:bg-gray-700">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">{{ __('voting.title') }}</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">{{ __('voting.created_by') }} <x-help key="voting.created_by" /></th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">{{ __('voting.closes_by') }} <x-help key="voting.closes_by" /></th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">{{ __('voting.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                                @foreach ($polls as $poll)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">{{ $poll->title }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap">{{ $poll->user->name }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap">{{ $poll->hasDeadline() ? $poll->end_time->isoFormat('LLL') : __('voting.no_deadline') }}</td>
                                        <td class="px-6 py-4">
                                            <div class="flex flex-wrap items-center gap-2">
                                                @if ($canManage)
                                                    <x-button :href="route('voting.edit', $poll)">{{ __('voting.manage_poll') }}</x-button> <x-help key="voting.manage_poll" />
                                                    <x-button variant="danger" :href="route('voting.destroy', $poll)" :data-submit-form="'delete-poll-'.$poll->id">{{ __('voting.delete_poll') }}</x-button> <x-help key="voting.delete_poll" />
                                                    <form id="delete-poll-{{ $poll->id }}" action="{{ route('voting.destroy', $poll) }}" method="POST" class="hidden">
                                                        @csrf
                                                        @method('DELETE')
                                                    </form>
                                                @endif
                                                <x-button :href="route('voting.show', $poll)">{{ __('voting.view_poll') }}</x-button> <x-help key="voting.view_poll" />
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </x-table-wrap>
                    @endif
                </x-card>
            @endforeach

            @if ($canManage)
                <div>
                    <x-button :href="route('createPoll')">{{ __('voting.create_new_poll') }}</x-button> <x-help key="voting.create_poll" />
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
