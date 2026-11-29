<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('questions.editor')" />
    </x-slot>

    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/classic/ckeditor.js"></script>



    <div class="flex flex-wrap">
        <!-- Sidebar -->
        <div class="w-full md:w-1/4 bg-gray-800 md:min-h-screen p-4">
            <a href="{{ route('questions.editor', ['question' => $question->id]) }}" class="block text-gray-100 underline">{{ __('questions.editor') }}</a>
            <a href="{{ route('questions.logs', ['question' => $question->id]) }}" class="block text-gray-100 underline">{{ __('questions.history') }}</a> <x-help key="questions.history" />
        </div>

        <!-- Split layout -->
        <div class="w-full md:w-3/4 p-4">
            @unless ($canAuthor)
                <h3 class="text-lg font-semibold mb-2 text-gray-800 dark:text-gray-200">{{ __('questions.title') }}</h3>
                <p class="mb-4 text-gray-800 dark:text-gray-200">{{ $question->title }}</p>
                @if ($question->max_marks !== null)
                    <p class="mb-4 text-sm text-gray-800 dark:text-gray-200">{{ __('questions.maximum_marks') }}: {{ $question->max_marks }}</p>
                @endif
                <h3 class="text-lg font-semibold mb-2 text-gray-800 dark:text-gray-200">{{ __('questions.content') }}</h3>
                <div class="prose max-w-none mb-4 text-gray-800 dark:text-gray-200 [&_img]:max-w-full">{!! \App\Support\RichText::clean($question->content) !!}</div>
            @else
            <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('questions.title') }}</h3>
            <form action="{{ route('questions.updateTitle', ['question' => $question->id]) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="mb-4">
                    <input id="title" type="text" name="title"
                        class="form-input w-full @error('title') border-red-500 @enderror"
                        value="{{ old('title', $question->title) }}" required>
                    @error('title')
                        <p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                </div>
                <div class="mb-4">
                    <label for="max_marks" class="text-sm text-gray-800 dark:text-gray-200">{{ __('questions.maximum_marks') }} <x-help key="questions.max_marks" /></label>
                    <input id="max_marks" type="number" name="max_marks" step="0.5" min="0.5" max="1000" required
                        class="form-input w-32 @error('max_marks') border-red-500 @enderror"
                        value="{{ old('max_marks', $question->max_marks) }}">
                    @error('max_marks')
                        <p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-start">

                    @if ($canAuthor)
                    <button type="submit"
                        class="btn btn-primary font-bold py-2 px-4 rounded-full focus:outline-none focus:shadow-outline">
                        {{ __('questions.update_title') }}
                    </button> <x-help key="questions.update_title" />
                @endif
<br>
                </div>
            </form>
            <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('questions.content') }}</h3>
            <!-- Text editor -->
            <form action="{{ route('questions.save-content', ['questionId' => $question->id]) }}" method="POST">
                @csrf
                <textarea name="content" id="editor">{{ $question->content }}</textarea>
                @if ($canAuthor)
                    <button type="submit"
                    class= "btn btn-primary font-bold py-2 px-4 rounded-full focus:outline-none focus:shadow-outline">{{ __('questions.save_content') }}</button> <x-help key="questions.save_content" />
                @endif

            </form><br>
            @if ($canAuthor)
            <form method="POST" action="{{ route('questions.generate-pdf', ['id' => $question->id]) }}" class="inline"
                data-confirm="{{ __('common.confirm_generate_pdf') }}">
                @csrf
                <button type="submit" class="btn btn-secondary text-white">{{ __('questions.generate_pdf') }}</button>
            </form> <x-help key="questions.generate_pdf" />
            @endif
            <script nonce="{{ Vite::cspNonce() }}">
                ClassicEditor
                    .create(document.querySelector('#editor'), {
                        toolbar: ['bold', 'italic', 'link', 'bulletedList', 'numberedList', 'imageUpload'],
                        ckfinder: {
                            uploadUrl: '{{ route('ckeditor.upload') }}?_token={{ csrf_token() }}', // Laravel route to handle uploads
                        }
                    })
                    .catch(error => {
                        console.error(error);
                    });
            </script>
            @endunless
        </div>

        <div class="w-full md:w-3/4 md:ml-auto p-4">
            @if ($question->file_path)
                <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('questions.preview') }}</h3>
                <!-- PDF preview -->
                    <!-- Embed the PDF -->
                    <iframe src="{{ asset($question->file_path) }}" width="100%" height="600px"
                        frameborder="0"></iframe>

            @endif
        </div>
</x-app-layout>
