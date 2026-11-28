<x-app-layout>
    <x-slot name="header">
        <h2 class="text-gray-800 dark:text-gray-200 font-semibold text-xl text-gray-800 leading-tight">
            {{ __('common.upload_submission') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('submissions.store') }}" enctype="multipart/form-data" class="w-full max-w-lg">
                @csrf

                <div class="mb-4">
                    <label for="student_id" class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">{{ __('common.student') }}</label>
                    <select id="student_id" name="student_id" class="form-select w-full @error('student_id') border-red-500 @enderror" required>
                        <option value="">{{ __('common.select_a_student') }}</option>
                        @foreach($students as $student)
                            <option value="{{ $student->id }}">{{ $student->name }} ({{ $student->serialNo }})</option>
                        @endforeach
                    </select>
                    @error('student_id')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="section_id" class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">{{ __('common.section') }}</label>
                    <select id="section_id" name="section_id" class="form-select w-full @error('section_id') border-red-500 @enderror" required>
                        <option value="">{{ __('common.select_a_section') }}</option>
                        @foreach($sections as $section)
                            <option value="{{ $section->id }}">{{ $section->title }}</option>
                        @endforeach
                    </select>
                    @error('section_id')
                        <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="files" class="font-semibold text-4xl text-gray-800 dark:text-gray-200 text-center mb-4">{{ __('common.pdf_or_photos') }}</label> <x-help key="submissions.pdf_file" />
                    <input id="files" type="file" name="files[]" multiple class="form-input w-full @if($errors->has('file') || $errors->has('files') || $errors->has('files.*')) border-red-500 @endif" accept=".pdf,.jpg,.jpeg,.png,image/jpeg,image/png,application/pdf" required>
                    @foreach (['file', 'files', 'files.*'] as $field)
                        @error($field)
                            <p class="text-red-500 text-xs italic mt-1">{{ $message }}</p>
                        @enderror
                    @endforeach
                </div>

                <div class="flex items-center justify-end">
                    <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline">
                        {{ __('common.upload') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
