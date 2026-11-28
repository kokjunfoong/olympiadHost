<!-- resources/views/students/index.blade.php -->

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl leading-tight">
            {{ __('students.students_list') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if($delegations->isNotEmpty())
            <form method="GET" action="{{ route('students.index') }}" class="mb-4 flex items-center gap-2">
                <label for="delegation-filter" class="text-sm text-gray-700 dark:text-gray-300">{{ __('students.delegation') }}</label>
                <select id="delegation-filter" name="delegation" class="rounded border-gray-300 text-sm">
                    <option value="">{{ __('students.all_delegations') }}</option>
                    @foreach($delegations as $d)
                    <option value="{{ $d->id }}" @selected($filter === $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="bg-gray-200 hover:bg-gray-300 text-sm py-1 px-3 rounded">{{ __('students.filter') }}</button>
            </form>
            @endif
            @if($students->isEmpty())
            <p class="text-gray-600 dark:text-gray-400 mb-4">{{ __('students.no_students_in_your_delegation') }}</p>
            @endif
            <!-- Students Table -->
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('students.delegation') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('students.serial_number_2') }} <x-help key="students.serial" /></th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('students.name') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('students.age') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('students.school') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('students.country') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('students.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @foreach($students as $student)
                        @php($seen = in_array((int) $student->delegation_id, $visible, true))
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap">{{ $student->delegation->name }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">{{ $student->serialNo }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">@if($seen)<a href="{{ route('students.show', $student) }}" class="text-blue-600 underline">{{ $student->name ?? '-' }}</a>@else - @endif</td>
                            <td class="px-6 py-4 whitespace-nowrap">{{ $seen ? ($student->age ?? '-') : '-' }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">{{ $seen ? ($student->school ?? '-') : '-' }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">{{ $seen ? ($student->country ?? '-') : '-' }}</td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($manageable === null || in_array((int) $student->delegation_id, $manageable, true))
                                <a href="{{ route('students.edit', $student) }}" class="text-blue-600 underline mr-2">{{ __('students.edit') }}</a>
                                @endif
                                @can('manage-exam')
                                <form action="{{ route('students.destroy', $student->id) }}" method="POST" data-confirm="Are you sure you want to delete this student?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="bg-red-500 hover:bg-red-700 font-bold py-2 px-4 rounded text-black focus:outline-none focus:shadow-outline">
                                        {{ __('students.delete') }}
                                    </button> <x-help key="students.delete_student" />
                                </form>
                                @endcan
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Create Student Button -->
            @if($manageable === null || $manageable !== [])
            <div class="mt-4">
                <a href="{{ route('student.create') }}"
                    class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline">
                    {{ __('students.add_new_student') }}
                </a> <x-help key="students.add_student" />
            </div>
            @endif
        </div>
    </div>
</x-app-layout>
