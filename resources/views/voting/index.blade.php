<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">{{ __('Voting') }}</h2>
    </x-slot>

    <!-- Add script block for redirection -->
    <script>
        function redirectToSection(sectionId) {
            window.location.href = '/sections/' + sectionId;
        }
    </script>


    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <!-- Live Polls Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 bg-white border-b border-gray-200">
                    <h3 class="font-semibold text-xl text-gray-800 mb-4">Live Polls</h3>
                    <table class="min-w-full divide-y divide-gray-200">
                        <!-- Table header -->
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Title</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Created By <x-help key="voting.created_by" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Closes By <x-help key="voting.closes_by" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Actions</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200">
                            <!-- Add table rows for Live Polls -->
                            @foreach ($livePolls as $poll)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->user->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->end_time }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if (auth()->user()->isGloballyGranted('manage-polls'))
                                        <a href="{{ route('voting.edit', $poll) }}" style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                        onmouseover="this.style.backgroundColor='#4f46e5'"
                                        onmouseout="this.style.backgroundColor='#6366f1'">Manage Poll</a> <x-help key="voting.manage_poll" /><br><br>


                                        <a href="{{ route('voting.destroy', $poll) }}"
                                            onclick="event.preventDefault(); document.getElementById('delete-poll-{{ $poll->id }}').submit();" style="background-color: #f44336; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                            onmouseover="this.style.backgroundColor='#d32f2f'"
                                            onmouseout="this.style.backgroundColor='#f44336'">
                                            Delete Poll
                                        </a> <x-help key="voting.delete_poll" /><br><br>

                                        <form id="delete-poll-{{ $poll->id }}" action="{{ route('voting.destroy', $poll) }}" method="POST" style="display: none;">
                                            @csrf
                                            @method('DELETE')
                                        </form>
                                    @endif

                                    <a href="{{ route('voting.show', $poll) }}" style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                    onmouseover="this.style.backgroundColor='#4f46e5'"
                                    onmouseout="this.style.backgroundColor='#6366f1'">View Poll</a> <x-help key="voting.view_poll" />



                                        <form id="delete-poll-{{ $poll->id }}"
                                            action="{{ route('voting.destroy', $poll) }}" method="POST"
                                            style="display: none;">
                                            @csrf
                                            @method('DELETE')
                                        </form>
                                    </td>
                                </tr>
                            @endforeach

                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Draft Polls Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mt-6">
                <div class="p-6 bg-white border-b border-gray-200">
                    <h3 class="font-semibold text-xl text-gray-800 mb-4">Draft Polls</h3>
                    <table class="min-w-full divide-y divide-gray-200">
                        <!-- Table header -->
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Title</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Created By <x-help key="voting.created_by" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Closes By <x-help key="voting.closes_by" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Actions</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200">
                            <!-- Add table rows for Draft Polls -->
                            @foreach ($draftPolls as $poll)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->user->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->end_time }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if (auth()->user()->isGloballyGranted('manage-polls'))

                                        <a href="{{ route('voting.edit', $poll) }}" style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                        onmouseover="this.style.backgroundColor='#4f46e5'"
                                        onmouseout="this.style.backgroundColor='#6366f1'">Manage Poll</a> <x-help key="voting.manage_poll" /><br><br>


                                        <a href="{{ route('voting.destroy', $poll) }}"
                                            onclick="event.preventDefault(); document.getElementById('delete-poll-{{ $poll->id }}').submit();"
                                            style="background-color: #f44336; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                            onmouseover="this.style.backgroundColor='#d32f2f'"
                                            onmouseout="this.style.backgroundColor='#f44336'">
                                            Delete Poll
                                        </a> <x-help key="voting.delete_poll" /><br><br>
                                        @endif
                                        <a href="{{ route('voting.show', $poll) }}"
                                        style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                        onmouseover="this.style.backgroundColor='#4f46e5'"
                                        onmouseout="this.style.backgroundColor='#6366f1'">View Poll</a> <x-help key="voting.view_poll" /><br>

                                        <form id="delete-poll-{{ $poll->id }}"
                                            action="{{ route('voting.destroy', $poll) }}" method="POST"
                                            style="display: none;">
                                            @csrf
                                            @method('DELETE')
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Closed Polls Table -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mt-6">
                <div class="p-6 bg-white border-b border-gray-200">
                    <h3 class="font-semibold text-xl text-gray-800 mb-4">Closed Polls</h3>
                    <table class="min-w-full divide-y divide-gray-200">
                        <!-- Table header -->
                        <thead class="bg-gray-50">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Title</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Created By <x-help key="voting.created_by" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Closes By <x-help key="voting.closes_by" /></th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                    Actions</th>
                            </tr>
                        </thead>
                        <!-- Table body -->
                        <tbody class="bg-white divide-y divide-gray-200">
                            <!-- Add table rows for Closed Polls -->
                            @foreach ($closedPolls as $poll)
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->title }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->user->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">{{ $poll->end_time }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if (auth()->user()->isGloballyGranted('manage-polls'))
                                        <a href="{{ route('voting.edit', $poll) }}"
                                        style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                        onmouseover="this.style.backgroundColor='#4f46e5'"
                                        onmouseout="this.style.backgroundColor='#6366f1'">Manage Poll</a> <x-help key="voting.manage_poll" /><br><br>

                                        <a href="{{ route('voting.destroy', $poll) }}"
                                            onclick="event.preventDefault(); document.getElementById('delete-poll-{{ $poll->id }}').submit();" style="background-color: #f44336; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                            onmouseover="this.style.backgroundColor='#d32f2f'"
                                            onmouseout="this.style.backgroundColor='#f44336'">
                                            Delete Poll
                                        </a> <x-help key="voting.delete_poll" /><br><br>

                                        <form id="delete-poll-{{ $poll->id }}"
                                            action="{{ route('voting.destroy', $poll) }}" method="POST"
                                            style="display: none;">
                                            @csrf
                                            @method('DELETE')
                                        </form>
                                        @endif

                                        <a href="{{ route('voting.show', $poll) }}"
                                        style="background-color: #6366f1; color: white; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; transition: background-color 0.3s;"
                                        onmouseover="this.style.backgroundColor='#4f46e5'"
                                        onmouseout="this.style.backgroundColor='#6366f1'">View Poll</a> <x-help key="voting.view_poll" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Create New Poll Button -->
            @if (auth()->user()->isGloballyGranted('manage-polls'))
                <div class="mt-4">
                    <a href="{{ route('createPoll') }}"
                        class="bg-blue-500 hover:bg-blue-600 text-white font-semibold py-2 px-4 rounded-lg">Create New
                        Poll</a> <x-help key="voting.create_poll" />
                </div>
            @endif
        </div>
</x-app-layout>
