<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('translation.front_page_heading', ['language' => $translation->language_label, 'page' => $page->title]).($isFinal ? ' '.__('common.heading_final_read_only') : '')" />
    </x-slot>

    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/classic/ckeditor.js"></script>
    <x-ckeditor-language />

    <div class="py-12">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4 text-gray-900 dark:text-gray-100">
            <h3 class="text-lg font-semibold">{{ __('translation.original_front_page_source', ['source' => \App\Support\SourceLanguage::current()]) }}</h3>
            <div class="rounded bg-white p-4 shadow dark:bg-gray-800">
                <p class="font-bold">{{ $page->title }}</p>
                <div class="prose max-w-none dark:prose-invert [&_img]:max-w-full">{!! \App\Support\RichText::clean($page->content) !!}</div>
            </div>
            <h3 class="text-lg font-semibold">{{ __('translation.translated_front_page') }}</h3>
            @if ($isFinal)
                <p class="text-sm">{{ __('translation.this_translation_is_final_the') }}</p>
            @endif
            <form method="POST" action="{{ route('translations.frontPage.update', [$translation->id, $page->section_id, $page->id]) }}">
                @csrf
                @method('PUT')
                <input type="text" name="title" value="{{ old('title', $mine?->title ?? $page->title) }}" required maxlength="255" @disabled($isFinal) class="form-input w-full mb-3 @error('title') border-red-500 @enderror">
                @error('title')<p class="mb-2 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                <textarea name="content" id="editor">{{ old('content', $mine?->content ?? $page->content) }}</textarea>
                @unless ($isFinal)
                    <x-button class="mt-4" variant="success" type="submit">{{ __('translation.save_translation') }}</x-button>
                @endunless
            </form>
            <script nonce="{{ Vite::cspNonce() }}">
                ClassicEditor
                    .create(document.querySelector('#editor'), { language: window.ckLanguage })
                    .then(editor => { @if ($isFinal) editor.enableReadOnlyMode('final'); @endif })
                    .catch(error => console.error(error));
            </script>
        </div>
    </div>
</x-app-layout>
