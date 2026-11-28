<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$student->name ?? $student->serialNo" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-gray-800 dark:text-gray-200">
            <dl class="grid grid-cols-2 gap-2 max-w-lg">
                <dt class="font-semibold">{{ __('students.serial_number') }}</dt><dd>{{ $student->serialNo }}</dd>
                <dt class="font-semibold">{{ __('students.name') }}</dt><dd>{{ $student->name ?? '-' }}</dd>
                <dt class="font-semibold">{{ __('students.age') }}</dt><dd>{{ $student->age ?? '-' }}</dd>
                <dt class="font-semibold">{{ __('students.school') }}</dt><dd>{{ $student->school ?? '-' }}</dd>
                <dt class="font-semibold">{{ __('students.country') }}</dt><dd>{{ $student->country ?? '-' }}</dd>
                <dt class="font-semibold">{{ __('students.delegation') }}</dt><dd>{{ $student->delegation->label }}</dd>
            </dl>
            <p class="text-xs text-gray-600 mt-4 dark:text-gray-400">{{ __('students.demo_site_use_made_up') }}</p>
            <div class="mt-4">
                <a href="{{ route('students.index') }}" class="text-blue-600 underline dark:text-blue-400">{{ __('students.back_to_the_list') }}</a>
                @if($canEdit)
                    <x-button variant="primary" class="ml-4" href="{{ route('students.edit', $student) }}">{{ __('students.edit') }}</x-button>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
