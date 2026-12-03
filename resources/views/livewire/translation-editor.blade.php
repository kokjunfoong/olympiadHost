<div class="min-h-screen bg-gray-100 p-3 text-gray-900 dark:bg-gray-900 dark:text-gray-100 sm:p-6">
    <!-- Header -->
    <x-slot name="header">
        <x-page-header :title="__('common.heading_translation_for_question', ['language' => $language, 'question' => $question->title, 'section' => $sectionName]).($isFinal ? ' '.__('common.heading_final_read_only') : '')" />
    </x-slot>

    <div class="flex flex-col lg:flex-row lg:space-x-6">
        <!-- Sidebar -->
        <aside class="lg:w-1/4 lg:self-start bg-white p-4 dark:bg-gray-800 sm:p-6 rounded-lg shadow-lg mb-6 lg:mb-0">
            <!-- Editor Button -->
            <x-button variant="primary" class="w-full mb-2">
                {{ __('translation.editor') }}
            </x-button>

            <!-- History Button -->
            <x-button variant="primary" class="w-full">
                {{ __('translation.history') }}
            </x-button>
        </aside>

        <!-- Main Content -->
        <main class="lg:w-3/4 space-y-6">
            <!-- Question Section -->
            <section class="bg-white dark:bg-gray-800 rounded-lg shadow-lg p-4 sm:p-6 space-y-6">
                <!-- Title Section -->
                <div>
                    <h3 class="text-xl font-semibold text-gray-900 dark:text-white">{{ __('translation.question_title') }}</h3>
                    <p class="bg-gray-100 dark:bg-gray-700 text-lg text-gray-900 dark:text-white font-bold p-3 rounded">{{ $question->title }}</p>
                </div>

                <div>
                    <label for="translatedTitle" class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('translation.translated_title') }}</label>
                    <input type="text" id="translatedTitle" name="title" form="translationForm" maxlength="255" value="{{ old('title', $questionTranslation->title) }}" placeholder="{{ $question->title }}" @disabled($isFinal) class="mt-1 w-full rounded border p-2 text-lg font-bold text-gray-900 dark:bg-gray-700 dark:text-white">
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ __('translation.translated_title_hint') }}</p>
                </div>

                @if ($outdated)
                    <div class="rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                        <a class="font-semibold underline" href="{{ route('questions.logs', ['question' => $question->id, 'since' => $questionTranslation->sourceSince()]) }}">{{ __('translation.english_changed', ['source' => \App\Support\SourceLanguage::current()]) }}</a>
                        @unless ($isFinal)
                            @can('translate', $questionTranslation->translation->delegation)
                                <form method="POST" action="{{ route('translations.markChecked', $questionTranslation->id) }}" class="mt-2">
                                    @csrf
                                    <x-button variant="secondary" type="submit">{{ __('translation.mark_checked') }}</x-button>
                                </form>
                            @endcan
                        @endunless
                    </div>
                @endif

                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('translation.original_question_source', ['source' => \App\Support\SourceLanguage::current()]) }}</h3>
                <textarea id="editor1" class="w-full h-40 p-2 border rounded" readonly>{{ \App\Support\RichText::clean($question->content) }}</textarea>

                @if ($glossary->isNotEmpty())
                    <div data-glossary>
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('translation.glossary_for_question') }}</h3>
                        <ul class="mt-2 space-y-1">
                            @foreach ($glossary as $term)
                                <li><span class="font-medium">{{ $term->english_term }}</span>: {{ $term->translated_term }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('translation.translated_question') }}</h3>
                <textarea name="content" id="editor2" class="w-full h-40 p-2 border rounded">{{ \App\Support\RichText::clean(old('content', $questionTranslation->content)) }}</textarea>

                @if ($isFinal)
                    <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('translation.this_translation_is_final_the') }} <x-help key="translation.final_readonly" /></p>
                @endif
                @if (is_array($conflict = session('translation_conflict')))
                    <div data-translation-conflict role="alert" class="rounded border border-amber-400 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                        <p class="font-semibold">{{ __('translation.their_version') }}</p>
                        <p>{{ __('translation.their_title') }}: {{ $conflict['title'] !== '' ? $conflict['title'] : __('translation.their_title_empty') }}</p>
                        <p class="mt-2 font-semibold">{{ __('translation.their_content') }}</p>
                        <pre class="mt-1 whitespace-pre-wrap font-sans">{{ \App\Support\RichText::clean($conflict['content'] ?? '') }}</pre>
                    </div>
                @endif
                <p id="translation-presence" hidden class="hidden text-sm text-gray-600 dark:text-gray-300" data-channel="translation.{{ $questionTranslation->translation_id }}" data-question="{{ $questionTranslation->id }}" data-me="{{ auth()->id() }}" data-this-question="{{ __('translation.this_question') }}">{{ __('translation.also_here') }} <span id="translation-presence-names"></span></p>
                <form id="translationForm" action="{{ route('translations.update', ['questionTranslationId' => $questionTranslation->id]) }}" method="POST">
                    @csrf
                    @method('PUT')

                    <!-- Hidden Input for New Translation Content -->
                    <input type="hidden" name="content" id="hiddenNewTranslation" value="{{ old('content') }}">
                    <input type="hidden" name="source_log_id" value="{{ \App\Models\QuestionTranslation::latestSourceLogId((int) $questionTranslation->question_id) }}">
                    <input type="hidden" name="base_updated_at" value="{{ old('base_updated_at', $questionTranslation->versionToken()) }}">

                    @if (is_array(session('translation_conflict')))
                        <label class="mb-2 flex items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                            <input type="checkbox" name="confirm_overwrite" value="1">
                            {{ __('translation.confirm_overwrite') }}
                        </label>
                    @endif

                    <!-- Save Translation Button -->
                    <x-button variant="success" type="submit" :disabled="$isFinal">
                        {{ __('translation.save_translation') }}
                    </x-button> <x-help key="translation.save" /><br>
                </form>

                @if (! $isFinal && app(\App\Ai\Contracts\AiClient::class)->available('translation'))
                <x-ai-warning />
                <form id="ai-translate" method="POST" action="{{ route('AItranslation', ['questionTranslationId' => $questionTranslation->id]) }}" class="flex flex-col items-start gap-3 mb-2 sm:flex-row sm:flex-wrap sm:items-center">
                    @csrf
                    <x-ai-model-picker feature="translation" name="translation_choice" />
                    <x-ai-model-picker feature="critique" name="critique_choice" />
                    <x-button variant="primary" type="submit">
                        {{ __('translation.generate_ai_translation') }}
                    </x-button>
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
                    <x-button variant="primary" type="submit">{{ __('translation.generate_pdf') }}</x-button>
                </form> <x-help key="translation.generate_pdf" /><br>
            </section>

            <!-- Translation Section -->
            <section>
                @if($questionTranslation->file_path)
                    <iframe src="{{ route('translationPDF.file', ['questionTranslationId' => $questionTranslation->id]) }}" width="100%" height="600px" frameborder="0"></iframe>
                @else
                    <!-- Optionally display a message or content if file_path is null -->
                    <p class="rounded-lg bg-white p-4 text-gray-700 shadow dark:bg-gray-800 dark:text-gray-300">{{ __('translation.no_file_available_to_display') }}</p>
                @endif
            </section>
        </main>
    </div>
</div>

<script src="https://cdn.ckeditor.com/ckeditor5/41.2.0/classic/ckeditor.js"></script>
<x-ckeditor-language />
<script nonce="{{ Vite::cspNonce() }}">
    let editor2Instance;

    // Initialize CKEditor for the first textarea (read-only mode)
    ClassicEditor
        .create(document.querySelector('#editor1'), { language: window.ckLanguage })
        .then(editor => {
            editor.enableReadOnlyMode('editor1'); // Set read-only mode
        })
        .catch(error => {
            console.error(error);
        });

    // Initialize CKEditor for the second textarea (editable)
    ClassicEditor
        .create(document.querySelector('#editor2'), { language: window.ckLanguage })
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

    // Echo is created by the deferred app module, so this inline script has to wait until the document is ready.
    document.addEventListener('DOMContentLoaded', function () {
        var line = document.getElementById('translation-presence');
        if (!line || !window.Echo || typeof window.olymLiveConnected !== 'function') {
            return;
        }
        var questionId = String(line.getAttribute('data-question'));
        var me = String(line.getAttribute('data-me'));
        var thisQuestion = line.getAttribute('data-this-question') || '';
        var namesEl = document.getElementById('translation-presence-names');
        var others = {};
        var questions = {};
        var joined = false;

        function render() {
            var parts = [];
            Object.keys(others).forEach(function (id) {
                if (id === me || !others[id]) {
                    return;
                }
                var name = others[id];
                if (String(questions[id] || '') === questionId) {
                    name += ' (' + thisQuestion + ')';
                }
                parts.push(name);
            });
            if (!parts.length) {
                line.hidden = true;
                line.classList.add('hidden');
                namesEl.textContent = '';
                return;
            }
            namesEl.textContent = parts.join(', ');
            line.hidden = false;
            line.classList.remove('hidden');
        }

        function remember(user) {
            if (!user || user.id == null) {
                return;
            }
            others[String(user.id)] = user.name || '';
        }

        function join() {
            if (joined || !window.olymLiveConnected()) {
                return;
            }
            joined = true;
            var presence = window.Echo.join(line.getAttribute('data-channel'));
            presence.here(function (users) {
                (users || []).forEach(remember);
                render();
                presence.whisper('editing', { id: me, question: questionId });
            }).joining(function (user) {
                remember(user);
                render();
                presence.whisper('editing', { id: me, question: questionId });
            }).leaving(function (user) {
                if (user && user.id != null) {
                    delete others[String(user.id)];
                    delete questions[String(user.id)];
                }
                render();
            }).listenForWhisper('editing', function (e) {
                if (!e || e.id == null) {
                    return;
                }
                questions[String(e.id)] = e.question;
                render();
            });
        }

        if (window.olymLiveConnected()) {
            join();
        } else {
            var conn = window.Echo.connector && window.Echo.connector.pusher && window.Echo.connector.pusher.connection;
            if (conn && conn.bind) {
                conn.bind('connected', join);
            }
        }
    });
</script>
