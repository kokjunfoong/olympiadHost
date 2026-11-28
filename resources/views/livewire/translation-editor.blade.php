<div class="min-h-screen bg-gray-900 p-6">
    <!-- Header -->
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ $language }} Translation for Question {{ $question->title }} of {{ $sectionName }}@if ($isFinal) (final, read-only)@endif
        </h2>
    </x-slot>

    <div class="flex flex-col lg:flex-row lg:space-x-6">
        <!-- Sidebar -->
        <aside class="lg:w-1/4 lg:self-start bg-gray-800 p-6 rounded-lg shadow-lg mb-6 lg:mb-0">
            <!-- Editor Button -->
            <button class="w-full bg-blue-500 hover:bg-blue-600 text-white font-semibold py-2 px-4 rounded-lg mb-2">
                {{ __('translation.editor') }}
            </button>

            <!-- History Button -->
            <button class="w-full bg-blue-500 hover:bg-blue-600 text-white font-semibold py-2 px-4 rounded-lg">
                {{ __('translation.history') }}
            </button>
        </aside>

        <!-- Main Content -->
        <main class="lg:w-3/4 space-y-6">
            <!-- Question Section -->
            <section class="bg-gray-800 rounded-lg shadow-lg p-6 space-y-6">
                <!-- Title Section -->
                <div>
                    <h3 class="text-xl font-semibold text-white">{{ __('translation.question_title') }}</h3>
                    <p class="bg-gray-700 text-lg text-white font-bold p-3 rounded">{{ $question->title }}</p>
                </div>

                <h3 class="text-lg font-semibold text-white">{{ __('translation.original_question') }}</h3>
                <textarea id="editor1" class="w-full h-40 p-2 border rounded" readonly>{{ \App\Support\RichText::clean($question->content) }}</textarea>

                <h3 class="text-lg font-semibold text-white">{{ __('translation.translated_question') }}</h3>
                <textarea name="content" id="editor2" class="w-full h-40 p-2 border rounded">{{ \App\Support\RichText::clean($questionTranslation->content) }}</textarea>

                @if ($isFinal)
                    <p class="text-sm text-gray-300">{{ __('translation.this_translation_is_final_the') }} <x-help key="translation.final_readonly" /></p>
                @endif
                <form id="translationForm" action="{{ route('translations.update', ['questionTranslationId' => $questionTranslation->id]) }}" method="POST">
                    @csrf
                    @method('PUT')

                    <!-- Hidden Input for New Translation Content -->
                    <input type="hidden" name="content" id="hiddenNewTranslation">

                    <!-- Save Translation Button -->
                    <button type="submit" @disabled($isFinal) class="bg-green-500 hover:bg-green-600 text-black font-bold py-2 px-4 rounded-full focus:outline-none focus:shadow-outline">
                        {{ __('translation.save_translation') }}
                    </button> <x-help key="translation.save" /><br>
                </form>

                @if (! $isFinal && app(\App\Ai\Contracts\AiClient::class)->available('translation'))
                <x-ai-warning />
                <form id="ai-translate" method="POST" action="{{ route('AItranslation', ['questionTranslationId' => $questionTranslation->id]) }}" class="flex flex-wrap items-center gap-3 mb-2">
                    @csrf
                    <x-ai-model-picker feature="translation" name="translation_choice" label-class="text-gray-100" />
                    <x-ai-model-picker feature="critique" name="critique_choice" label-class="text-gray-100" />
                    <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-black font-bold py-2 px-4 rounded-full focus:outline-none">
                        {{ __('translation.generate_ai_translation') }}
                    </button>
                    <x-help key="translation.ai_generate" />
                </form>
                @endif
                @if (! $isFinal && app(\App\Ai\Contracts\AiClient::class)->available('translation') && auth()->user()->can('translate', $questionTranslation->translation->delegation))
                    <div id="model-compare">
                        <livewire:translation-compare :question-translation-id="$questionTranslation->id" />
                    </div>
                @endif
                <form method="POST" action="{{ route('translationPDF', ['questionTranslationId' => $questionTranslation->id]) }}" class="inline">
                    @csrf
                    <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-2 px-4 rounded-full focus:outline-none">{{ __('translation.generate_pdf') }}</button>
                </form> <x-help key="translation.generate_pdf" /><br>
            </section>

            <!-- Translation Section -->
            <section>
                @if($questionTranslation->file_path)
                    <iframe src="{{ route('translationPDF.file', ['questionTranslationId' => $questionTranslation->id]) }}" width="100%" height="600px" frameborder="0"></iframe>
                @else
                    <!-- Optionally display a message or content if file_path is null -->
                    <p>{{ __('translation.no_file_available_to_display') }}</p>
                @endif
            </section>
        </main>
    </div>
</div>

<script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/classic/ckeditor.js"></script>
<script nonce="{{ Vite::cspNonce() }}">
    let editor2Instance;

    // Initialize CKEditor for the first textarea (read-only mode)
    ClassicEditor
        .create(document.querySelector('#editor1'))
        .then(editor => {
            editor.enableReadOnlyMode('editor1'); // Set read-only mode
        })
        .catch(error => {
            console.error(error);
        });

    // Initialize CKEditor for the second textarea (editable)
    ClassicEditor
        .create(document.querySelector('#editor2'))
        .then(editor => {
            editor2Instance = editor; // Save editor instance to use later
            @if ($isFinal)
            editor.enableReadOnlyMode('final');
            @endif
        })
        .catch(error => {
            console.error(error);
        });

    window.addEventListener('compare-use', function(event) {
        if (editor2Instance) {
            editor2Instance.setData(event.detail.text);
        }
    });

    // Update hidden input with the content of the editor before form submission
    document.getElementById('translationForm').addEventListener('submit', function() {
        if (editor2Instance) {
            document.getElementById('hiddenNewTranslation').value = editor2Instance.getData();
        }
    });
</script>
