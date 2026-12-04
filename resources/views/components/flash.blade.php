@php($showErrors = $errors->any() && ! request()->routeIs('student.create', 'student.store', 'students.edit', 'students.update', 'create', 'questions.create', 'questions.editor', 'sections.show', 'comments.create', 'comment.show', 'users.create', 'users.grants', 'delegations.create', 'submissions.upload', 'additions.headerEditor', 'additions.footerEditor', 'moderation.show', 'profile', 'translation.create', 'createPoll', 'voting.edit', 'glossary.index', 'ui-translations.index'))
@if (session()->has('success') || session()->has('error') || $showErrors)
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4 space-y-2" data-flash>
        @if (session('success'))
            <div class="bg-green-50 border border-green-400 text-green-800 dark:bg-green-950 dark:border-green-700 dark:text-green-200 px-4 py-3 rounded" role="status">
                <strong class="font-bold">{{ __('common.success') }}</strong>
                <span class="block sm:inline">{{ session('success') }}</span>
            </div>
        @endif
        @if (session('error'))
            <div class="bg-red-50 border border-red-400 text-red-800 dark:bg-red-950 dark:border-red-700 dark:text-red-200 px-4 py-3 rounded" role="alert">
                <strong class="font-bold">{{ __('common.error') }}</strong>
                <span class="block sm:inline">{{ session('error') }}</span>
            </div>
        @endif
        @if ($showErrors)
            <div class="bg-red-50 border border-red-400 text-red-800 dark:bg-red-950 dark:border-red-700 dark:text-red-200 px-4 py-3 rounded" role="alert">
                <ul class="list-disc ps-5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif
