<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$page ? __('sections.edit_front_page') : __('sections.add_front_page')" />
    </x-slot>

    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/classic/ckeditor.js"></script>
    <x-ckeditor-language />

    <div class="py-12">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ $page ? route('front-pages.update', [$section, $page]) : route('front-pages.store', $section) }}">
                @csrf
                @if ($page) @method('PUT') @endif
                <label for="front-page-title" class="block text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('sections.front_page_title') }}</label>
                <input id="front-page-title" type="text" name="title" value="{{ old('title', $page?->title) }}" required maxlength="255" class="form-input w-full mb-1 @error('title') border-red-500 @enderror">
                <p class="mb-3 text-sm text-gray-600 dark:text-gray-400">{{ __('sections.front_page_hint') }}</p>
                @error('title')<p class="mb-2 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                <textarea name="content" id="editor">{{ old('content', $page?->content) }}</textarea>
                <div class="mt-4 flex gap-3">
                    <x-button variant="primary" type="submit">{{ __('sections.save_front_page') }}</x-button>
                    <x-button variant="secondary" href="{{ route('sections.show', $section) }}">{{ __('sections.back_to_section') }}</x-button>
                </div>
            </form>
            <script nonce="{{ Vite::cspNonce() }}">
                ClassicEditor
                    .create(document.querySelector('#editor'), {
                        language: window.ckLanguage,
                        toolbar: ['bold', 'italic', 'link', 'bulletedList', 'numberedList', 'imageUpload'],
                        ckfinder: { uploadUrl: '{{ route('ckeditor.upload') }}?_token={{ csrf_token() }}' }
                    })
                    .catch(error => console.error(error));
            </script>
        </div>
    </div>
</x-app-layout>
