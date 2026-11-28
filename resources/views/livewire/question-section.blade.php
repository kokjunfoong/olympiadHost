<div class="rounded-lg shadow-md mb-4 p-4">
    <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('common.title') }}</h3>
    <h3 class="bg-white font-bold text-lg mb-2 dark:bg-gray-800 dark:text-gray-200">{{ $title }}</h3><br>
    <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('common.original_question') }}</h3>
    <h4 class="bg-white dark:bg-gray-800 dark:text-gray-200">{!! \App\Support\RichText::clean($content) !!}</h4><br>
    <h3 class="text-lg font-semibold mb-4 text-gray-800 dark:text-gray-200">{{ __('common.translated_question') }}</h3>

    <div class="bg-white rounded-lg shadow-md mb-4 p-4 dark:bg-gray-800 dark:text-gray-200">
        <div class="row">
            <div class="col">
                <textarea name="content" id="editor" class="w-100"></textarea>
            </div>
        </div>
    </div>
    <button type="submit"
        class= "text-white font-bold py-2 px-4 rounded-full focus:outline-none focus:shadow-outline">{{ __('common.save_translation') }}
    </button>
    <a href="{{ route('translation.AI', ['question_id' => $question->id]) }}" class="btn btn-primary text-white">
        {{ __('common.ai_translation') }}
    </a>
</div>
