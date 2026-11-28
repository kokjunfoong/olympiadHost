<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl leading-tight">{{ __('students.edit_serial', ['serial' => $student->serialNo]) }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('students.update', $student) }}" class="w-full max-w-lg">
                @csrf
                @method('PUT')
                @include('students._form')
                <div class="flex items-center justify-end">
                    <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline">{{ __('students.save_student') }}</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
