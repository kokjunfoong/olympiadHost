<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('students.create_new_student')" />
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('student.store') }}" class="w-full max-w-lg">
                @csrf
                @include('students._form')
                <div class="flex items-center justify-end">
                    <x-button variant="primary" type="submit">{{ __('students.create_student') }}</x-button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
