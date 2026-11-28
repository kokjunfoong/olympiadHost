<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl leading-tight">{{ $student->name ?? $student->serialNo }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 text-gray-800 dark:text-gray-200">
            <dl class="grid grid-cols-2 gap-2 max-w-lg">
                <dt class="font-semibold">{{ __('students.serial_number') }}</dt><dd>{{ $student->serialNo }}</dd>
                <dt class="font-semibold">{{ __('students.name') }}</dt><dd>{{ $student->name ?? '-' }}</dd>
                <dt class="font-semibold">{{ __('students.age') }}</dt><dd>{{ $student->age ?? '-' }}</dd>
                <dt class="font-semibold">{{ __('students.school') }}</dt><dd>{{ $student->school ?? '-' }}</dd>
                <dt class="font-semibold">{{ __('students.country') }}</dt><dd>{{ $student->country ?? '-' }}</dd>
                <dt class="font-semibold">{{ __('students.delegation') }}</dt><dd>{{ $student->delegation->name }}</dd>
            </dl>
            <p class="text-xs text-gray-500 mt-4">{{ __('students.demo_site_use_made_up') }}</p>
            <div class="mt-4">
                <a href="{{ route('students.index') }}" class="text-blue-600 underline">{{ __('students.back_to_the_list') }}</a>
                @if($canEdit)
                    <a href="{{ route('students.edit', $student) }}" class="ml-4 bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">{{ __('students.edit') }}</a>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
