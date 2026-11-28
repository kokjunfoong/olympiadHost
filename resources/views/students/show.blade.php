<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl leading-tight">{{ $student->name ?? $student->serialNo }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 text-gray-800 dark:text-gray-200">
            <dl class="grid grid-cols-2 gap-2 max-w-lg">
                <dt class="font-semibold">Serial number</dt><dd>{{ $student->serialNo }}</dd>
                <dt class="font-semibold">Name</dt><dd>{{ $student->name ?? '-' }}</dd>
                <dt class="font-semibold">Age</dt><dd>{{ $student->age ?? '-' }}</dd>
                <dt class="font-semibold">School</dt><dd>{{ $student->school ?? '-' }}</dd>
                <dt class="font-semibold">Country</dt><dd>{{ $student->country ?? '-' }}</dd>
                <dt class="font-semibold">Delegation</dt><dd>{{ $student->delegation->name }}</dd>
            </dl>
            <p class="text-xs text-gray-500 mt-4">Demo site: use made-up names only.</p>
            <div class="mt-4">
                <a href="{{ route('students.index') }}" class="text-blue-600 underline">Back to the list</a>
                @if($canEdit)
                    <a href="{{ route('students.edit', $student) }}" class="ml-4 bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">Edit</a>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
