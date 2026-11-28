<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('students.edit_serial', ['serial' => $student->serialNo])" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('students.update', $student) }}" class="w-full max-w-lg">
                @csrf
                @method('PUT')
                @include('students._form')
                <div class="flex items-center justify-end">
                    <x-button variant="primary" type="submit">{{ __('students.save_student') }}</x-button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
