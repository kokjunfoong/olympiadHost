<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('comments.comments')" />
    </x-slot>

    <script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/classic/ckeditor.js"></script>

    <div class="flex flex-wrap">
        <!-- Left side: Preview -->
        <div class="w-full md:w-1/2 p-4">
            <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('comments.header') }}</h3>
            <!-- Display the current title -->
            <p class="text-gray-800 dark:text-gray-200">{{ $question->title }}</p>

            <!-- Display the current content -->
            <div class="mb-4">
                <label for="content" class="block text-gray-800 dark:text-gray-200 text-sm font-bold mb-2">{{ __('comments.content') }}</label>
                <textarea name="content" id="editor" contenteditable="false">{{ $question->content }}</textarea>
            </div>
            <script nonce="{{ Vite::cspNonce() }}">
                ClassicEditor
                    .create(document.querySelector('#editor'))
                    .then(editor => {
                        const toolbarElement = editor.ui.view.toolbar.element;

                        editor.on('change:isReadOnly', (evt, propertyName, isReadOnly) => {
                            if (isReadOnly) {
                                toolbarElement.style.display = 'none';
                            } else {
                                toolbarElement.style.display = 'flex';
                            }
                        });
                    })
                    .catch(error => {
                        console.error(error);
                    });
            </script>
            @if (auth()->user()->isGloballyGranted('manage-polls') && app(\App\Ai\Contracts\AiClient::class)->available('comment_grouping'))
            <div class="mb-3 w-full basis-full">
                <x-ai-warning />
            </div>
            <form method="POST" action="{{ route('comments.categorize', ['question_id' => $question->id]) }}" class="flex flex-wrap items-center gap-3">
                @csrf
                <x-ai-model-picker feature="comment_grouping" name="choice" />
                <button type="submit" class="btn btn-primary text-white">{{ ($grouping ?? null) ? __('comments.run_again') : __('comments.categorize_comments') }}</button> <x-help key="comments.categorize" />
                @error('choice')<p class="mt-1 w-full basis-full text-sm font-medium text-red-300">{{ $message }}</p>@enderror
            </form>
            @endif
            @if (auth()->user()->isGloballyGranted('manage-polls'))
                <x-comment-grouping :question="$question" :grouping="$grouping ?? null" :history="$history ?? collect()" />
            @endif
        </div>

        <!-- Right side: Comment Section -->
        <div class="w-full md:w-1/2 bg-slate-800 p-4">
            <h3 class="text-white text-lg font-semibold mb-4">{{ __('comments.comments') }}</h3>
            <!-- Display actual comments -->
            <div class="mb-4">
                @forelse ($question->comments->reverse() as $comment)
                    <div class="flex mb-2">
                        <div class="w-12 h-12 bg-gray-400 rounded-full mr-4"></div>
                        <div>
                            <p class="text-white font-semibold">{{ $comment->user->name }}</p>
                            <div class="text-gray-400">{!! \App\Support\RichText::clean($comment->content) !!}</div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-300 text-center py-4">{{ __('comments.no_comments_yet') }}</p>
                @endforelse

            </div>
        </div>

        <!-- New comment button -->
        <div class="flex w-full items-center justify-end gap-2 p-4">
            @can('comment')
            <button data-href="{{ route('comments.create', ['question_id' => $question->id]) }}"
                class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                {{ __('comments.add_new_comment') }}
            </button> <x-help key="comments.add_comment" />
            @endcan

        </div>
    </div>
    </div>
</x-app-layout>
