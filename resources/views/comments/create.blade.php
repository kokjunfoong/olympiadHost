<!-- resources/views/comments/create.blade.php -->

<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('comments.create_comment')" />
    </x-slot>

    <div class="container mx-auto mt-6">
        <form action="{{ route('comments.store', ['question' => $question_id]) }}" method="POST">
            @csrf

            <div class="mb-4">
                <label for="content" class="block text-gray-700 text-sm font-bold mb-2 dark:text-gray-300">{{ __('comments.content') }}</label> <x-help key="comments.comment_text" />
                <textarea name="content" id="content" class="form-textarea w-full @error('content') border-red-500 @enderror"
                    rows="5" required>{{ old('content') }}</textarea>
                @error('content')
                    <p class="mt-1 text-sm font-medium text-red-700 dark:text-red-300">{{ $message }}</p>
                @enderror
            </div>

            <x-button variant="primary" type="submit">
                {{ __('comments.add_new_comment') }}
            </x-button>
        </form>


    </div>
</x-app-layout>
