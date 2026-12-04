<?php

use App\Http\Controllers\AdditionController;
use App\Http\Controllers\AiAdapterController;
use App\Http\Controllers\AiAdminController;
use App\Http\Controllers\AnswerReadingController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\CommentsController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\FrontPageController;
use App\Http\Controllers\FrontPageTranslationController;
use App\Http\Controllers\GlossaryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImageUploadController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\PDFController;
use App\Http\Controllers\QuestionsController;
use App\Http\Controllers\ResultsController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\ShowcaseController;
use App\Http\Controllers\SourceLanguageController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\SubmissionsController;
use App\Http\Controllers\TranslationController;
use App\Http\Controllers\UiTranslationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VotingController;
use App\Models\Question;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index']);

Route::post('/guest', [HomeController::class, 'login'])
    ->middleware(['guest', 'throttle:10,1'])
    ->name('guest.login');

Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

// The profile stays reachable for a signed-in user with no grants.
Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

// Everything below needs a signed-in user; its read pages need `view` on some
// delegation (EnsureCanRead), and per-route permissions narrow it further.
Route::middleware(['auth', 'can.read'])->group(function () {

    Route::get('/ai/models', [AiAdapterController::class, 'catalog'])->name('ai.models');

    Route::get('/sections', [SectionController::class, 'index'])->name('sections.index');
    Route::get('/sections/{section}', [SectionController::class, 'show'])->name('sections.show');

    // Define a route for creating a new question for a specific section

    // Questions

    // Group routes requiring authentication and verification
    // The host writes every section; with olym.demo.leader_authoring a leader writes their own delegation's.
    Route::middleware(['auth', 'verified', 'section.author'])->group(function () {
        // Questions routes
        Route::get('/questions/create/{section}', [QuestionsController::class, 'create'])->name('questions.create');
        Route::post('/questions', [QuestionsController::class, 'store'])->name('questions.store');
        Route::delete('/questions/{question}', [QuestionsController::class, 'destroy'])->name('questions.destroy');
        Route::put('/questions/{question}/update-title', [QuestionsController::class, 'updateTitle'])->name('questions.updateTitle');
        Route::post('/questions/{questionId}/save-content', [QuestionsController::class, 'saveContent'])->name('questions.save-content');
        // Rendering the PDF writes a file and the question's file_path, so it is a POST.
        Route::post('/questions/generate-pdf/{id}', [PDFController::class, 'generatePDF'])->name('questions.generate-pdf');
    });

    Route::get('/questions/{question}/editor', [QuestionsController::class, 'editor'])->name('questions.editor');

    Route::get('/questions/{question}/logs', [QuestionsController::class, 'showLogs'])->name('questions.logs');

    // The landing page after login (config olym.landing): feature cards with links into live examples.
    Route::get('showcase', [ShowcaseController::class, 'index'])->name('showcase');

    // Define the dashboard route
    Route::get('dashboard', [SectionController::class, 'dashboard'])
        ->middleware(['auth', 'verified'])
        ->name('dashboard');

    // Sections Route
    Route::middleware(['auth', 'section.author'])->group(function () {
        Route::get('/create', [SectionController::class, 'create'])->name('create');
        Route::post('/sections', [SectionController::class, 'store'])->name('sections.store');
        Route::put('/sections/{section}', [SectionController::class, 'update'])->name('sections.update');
        Route::delete('/sections/{section}', [SectionController::class, 'delete'])->name('sections.delete');
        Route::post('/sections/{section}/share', [SectionController::class, 'share'])->name('sections.share');
        Route::get('/sections/{section}/front-pages/create', [FrontPageController::class, 'create'])->name('front-pages.create');
        Route::post('/sections/{section}/front-pages', [FrontPageController::class, 'store'])->name('front-pages.store');
        Route::get('/sections/{section}/front-pages/{page}/edit', [FrontPageController::class, 'edit'])->name('front-pages.edit')->whereNumber('page');
        Route::put('/sections/{section}/front-pages/{page}', [FrontPageController::class, 'update'])->name('front-pages.update')->whereNumber('page');
        Route::delete('/sections/{section}/front-pages/{page}', [FrontPageController::class, 'destroy'])->name('front-pages.destroy')->whereNumber('page');
        Route::post('/sections/{section}/front-pages/{page}/move', [FrontPageController::class, 'move'])->name('front-pages.move')->whereNumber('page');
    });

    // Downloads Route
    Route::get('/downloads/translations', [DownloadController::class, 'translations'])->name('downloads.translations');
    // Draft downloads: same view-drafts rule as the translation workspace.
    // The 'download' mode also lets everyone through for a section its owner has shared (read only).
    Route::middleware(['check.translation.delegation:view-drafts,download'])->group(function () {
        Route::get('/downloads/translations/{translationId}/sectionsTranslated', [DownloadController::class, 'sectionsTranslated'])->name('downloads.sectionsTranslated');
        Route::get('/downloads/translations/{translationId}/sections/{sectionId}', [PDFController::class, 'downloadTranslatedSectionPDF'])->name('downloads.downloadTranslatedPdf');
        Route::get('/translationPDF/{questionTranslationId}/file', [PDFController::class, 'translationFile'])->name('translationPDF.file');
    });

    // Download untranslated
    Route::get('/downloads/untranslated', [DownloadController::class, 'sectionsUntranslated'])->name('downloads.sectionsUntranslated');
    Route::get('/downloads/untranslated/sections/{sectionId}', [PDFController::class, 'downloadUntranslatedSectionPDF'])->name('downloads.downloadUntranslatedPdf');

    // Comments Route
    Route::get('comments', [CommentsController::class, 'index'])
        ->middleware(['auth', 'verified'])
        ->name('comments');

    Route::get('/comments/{section}', [CommentsController::class, 'showQuestion'])->name('comments.questions');
    Route::get('/comment/{question}', [CommentsController::class, 'show'])->name('comment.show');
    Route::get('/comments/create/{question_id}', [CommentsController::class, 'create'])->name('comments.create')->middleware('can:comment');
    Route::post('/comments/{question}', [CommentsController::class, 'store'])->name('comments.store')->middleware('can:comment');

    // Voting Route
    Route::get('/voting', [VotingController::class, 'index'])->name('voting.index');
    Route::get('/voting/{poll}', [VotingController::class, 'show'])->name('voting.show');
    Route::post('/voting', [VotingController::class, 'store'])->name('voting.store')->middleware('can.global:manage-polls');

    Route::middleware(['can.global:manage-polls'])->group(function () {
        Route::delete('/voting/{poll}', [VotingController::class, 'delete'])->name('voting.destroy');
        Route::get('/voting/{poll}/manage', [VotingController::class, 'manage'])->name('voting.edit');
        Route::get('createPoll', [VotingController::class, 'create'])->name('createPoll');
    });

    Route::post('/unvote/{option}', [VotingController::class, 'unvote'])->name('unvote')->middleware('can:vote');

    // Users Routes
    Route::get('/settings/source-language', [SourceLanguageController::class, 'edit'])->name('settings.source-language')->middleware('can.global:manage-users');
    Route::put('/settings/source-language', [SourceLanguageController::class, 'update'])->name('settings.source-language.update')->middleware('can.global:manage-users');
    Route::get('/users', [UserController::class, 'index'])->name('users.index')->middleware('can.global:manage-users');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create')->middleware('can.global:manage-users');
    Route::post('/users', [UserController::class, 'store'])->name('users.store')->middleware('can.global:manage-users');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy')->middleware('can.global:manage-users');

    // Translation Routes
    Route::get('/translation', [TranslationController::class, 'index'])->name('translation.index');

    Route::middleware(['can.global:manage-exam'])->group(function () {
        Route::get('/translation/create', [TranslationController::class, 'create'])->name('translation.create');
    });

    Route::middleware(['check.translation.delegation:view-drafts'])->group(function () {
        Route::post('/translations/{translationId}/reopen', [TranslationController::class, 'reopen'])->name('translations.reopen')->whereNumber('translationId');
        Route::post('/translations/{translationId}/sections/{sectionId}/reopen', [TranslationController::class, 'reopen'])->name('translations.reopenSection')->whereNumber(['translationId', 'sectionId']);
        Route::get('/translations/{translationId}/section', [TranslationController::class, 'section'])->name('translation.sections');
        Route::get('/translations/{translationId}/sections/{sectionId}/questions', [TranslationController::class, 'showQuestions'])->name('translations.questions');
        Route::get('/translations/{translationId}/sections/{sectionId}/front-pages/{pageId}', [FrontPageTranslationController::class, 'edit'])->name('translations.frontPage')->whereNumber(['translationId', 'sectionId', 'pageId']);
    });

    Route::middleware(['check.translation.delegation:translate'])->group(function () {
        Route::put('/translations/{translationId}/sections/{sectionId}/front-pages/{pageId}', [FrontPageTranslationController::class, 'update'])->name('translations.frontPage.update')->whereNumber(['translationId', 'sectionId', 'pageId']);
        Route::post('/translations/{translationId}/finalise', [TranslationController::class, 'finalise'])->name('translations.finalise')->whereNumber('translationId');
        Route::post('/translations/{translationId}/sections/{sectionId}/finalise', [TranslationController::class, 'finalise'])->name('translations.finaliseSection')->whereNumber(['translationId', 'sectionId']);
        Route::get('/question-translation/{questionTranslation}/editor', [TranslationController::class, 'editor'])->name('question-translation.editor');
        Route::get('/translations/{translationId}/{sectionId}', [TranslationController::class, 'createTranslation'])->name('translations.createTranslation');
        // Rendering the PDF writes a file and the row's file_path, so it is a POST.
        Route::post('/translationPDF/{questionTranslationId}', [PDFController::class, 'translationPDF'])->name('translationPDF');
        Route::post('/translation/ai/{questionTranslationId}', [TranslationController::class, 'aiTranslation'])->name('AItranslation');
        Route::put('/translation/{questionTranslationId}', [TranslationController::class, 'updateTranslation'])->name('translations.update');
        Route::post('/translation/{questionTranslationId}/mark-checked', [TranslationController::class, 'markChecked'])->name('translations.markChecked');
    });

    // Site-wide glossary rows are a tournament-wide exam setting. Delegation rows need translate on that delegation.
    Route::get('/glossary', [GlossaryController::class, 'index'])->name('glossary.index');
    Route::get('/glossary/export', [GlossaryController::class, 'export'])->name('glossary.export');
    Route::middleware(['can.global:manage-exam'])->group(function () {
        Route::post('/glossary/site', [GlossaryController::class, 'storeSite'])->name('glossary.site.store');
        Route::post('/glossary/site/import', [GlossaryController::class, 'importSite'])->name('glossary.site.import');
        Route::put('/glossary/site/{id}', [GlossaryController::class, 'updateSite'])->name('glossary.site.update')->whereNumber('id');
        Route::delete('/glossary/site/{id}', [GlossaryController::class, 'destroySite'])->name('glossary.site.destroy')->whereNumber('id');
    });
    Route::post('/glossary/{delegation}', [GlossaryController::class, 'store'])->name('glossary.store')->middleware('can:translate,delegation')->whereNumber('delegation');
    Route::post('/glossary/{delegation}/import', [GlossaryController::class, 'import'])->name('glossary.import')->middleware('can:translate,delegation')->whereNumber('delegation');
    Route::put('/glossary/{delegation}/{id}', [GlossaryController::class, 'update'])->name('glossary.update')->middleware('can:translate,delegation')->whereNumber(['delegation', 'id']);
    Route::delete('/glossary/{delegation}/{id}', [GlossaryController::class, 'destroy'])->name('glossary.destroy')->middleware('can:translate,delegation')->whereNumber(['delegation', 'id']);

    // Grants: role bundles per delegation
    Route::middleware(['can.global:manage-users'])->group(function () {
        Route::get('/users/{user}/grants', [UserController::class, 'grants'])->name('users.grants');
        Route::post('/users/{user}/grants', [UserController::class, 'storeGrant'])->name('users.grants.store');
        Route::delete('/users/{user}/grants', [UserController::class, 'destroyGrant'])->name('users.grants.destroy');
        Route::get('/admin/ai', [AiAdminController::class, 'index'])->name('ai.settings');
        Route::put('/admin/ai/{feature}', [AiAdminController::class, 'update'])->name('ai.settings.update');
        Route::delete('/admin/ai/{feature}', [AiAdminController::class, 'reset'])->name('ai.settings.reset');
        Route::get('/admin/ai/models/{provider}', [AiAdminController::class, 'models'])->name('ai.settings.models');
        Route::get('/admin/ai/usage', [AiAdminController::class, 'usage'])->name('ai.usage');
        Route::get('/admin/ai/adapters', [AiAdapterController::class, 'index'])->name('ai.adapters');
        Route::put('/admin/ai/adapters/features/{feature}', [AiAdapterController::class, 'updateFeature'])->name('ai.adapters.feature.update');
        Route::post('/admin/ai/adapters/models', [AiAdapterController::class, 'storeModel'])->name('ai.adapters.models.store');
        Route::delete('/admin/ai/adapters/models/{id}', [AiAdapterController::class, 'destroyModel'])->name('ai.adapters.models.destroy');
    });

    Route::post('/vote/{option}', [VotingController::class, 'vote'])->name('vote')->middleware('can:vote');

    // submissions
    Route::get('/submissions', [SubmissionsController::class, 'index'])->name('submissions.index');

    Route::middleware(['can:upload-submissions'])->group(function () {
        Route::get('/submissions/upload', [SubmissionsController::class, 'upload'])->name('submissions.upload');
        Route::post('/submissions/store', [SubmissionsController::class, 'store'])->name('submissions.store');
    });
    Route::middleware(['can.global:manage-exam'])->group(function () {
        Route::delete('submissions/{id}', [SubmissionsController::class, 'destroy'])->name('submissions.destroy');
    });

    // Routes for downloading and deleting submissions
    Route::get('submissions/{id}/versions', [SubmissionsController::class, 'versions'])->name('submissions.versions')->whereNumber('id');
    Route::get('submissions/{id}/download', [SubmissionsController::class, 'download'])->name('submissions.download');

    // moderation
    Route::get('moderation', [ModerationController::class, 'index'])->name('moderation.index');
    Route::get('moderation/{delegation}/sections', [ModerationController::class, 'showSections'])->name('moderation.sections')->middleware('can:view,delegation');
    Route::get('moderation/{delegation_id}/{section_id}', [ModerationController::class, 'show'])->name('moderation.show')->middleware('can:view,delegation_id');
    Route::post('moderation/{delegation_id}/{section_id}/save', [ModerationController::class, 'saveMarks'])->name('moderation.saveMarks')->middleware('can:grade,delegation_id');
    Route::post('moderation/{delegation_id}/{section_id}/submit', [ModerationController::class, 'submit'])->name('moderation.submit')->middleware('can:grade,delegation_id')->whereNumber(['delegation_id', 'section_id']);
    Route::post('moderation/{delegation_id}/{section_id}/moderate', [ModerationController::class, 'moderate'])->name('moderation.moderate')->middleware('can:manage-exam,delegation_id')->whereNumber(['delegation_id', 'section_id']);
    Route::post('moderation/{delegation_id}/{section_id}/approve', [ModerationController::class, 'approve'])->name('moderation.approve')->middleware('can:review,delegation_id')->whereNumber(['delegation_id', 'section_id']);
    Route::post('moderation/{delegation_id}/{section_id}/send-back', [ModerationController::class, 'sendBack'])->name('moderation.sendBack')->middleware('can:review,delegation_id')->whereNumber(['delegation_id', 'section_id']);
    Route::post('moderation/{delegation_id}/{section_id}/unlock', [ModerationController::class, 'unlock'])->name('moderation.unlock')->middleware('can:manage-exam,delegation_id')->whereNumber(['delegation_id', 'section_id']);
    Route::post('moderation/{delegation_id}/{section_id}/read/{submission}', [AnswerReadingController::class, 'read'])->name('moderation.readSheet')->middleware('can:grade,delegation_id')->whereNumber(['delegation_id', 'section_id', 'submission']);
    Route::get('moderation/{delegation_id}/{section_id}/readings/{reading}', [AnswerReadingController::class, 'review'])->name('moderation.reading')->middleware('can:grade,delegation_id')->whereNumber(['delegation_id', 'section_id', 'reading']);

    // results
    Route::get('results', [ResultsController::class, 'index'])->name('results.index');
    Route::get('results/export.csv', [ResultsController::class, 'csv'])->name('results.csv');
    Route::get('results/export.xlsx', [ResultsController::class, 'xlsx'])->name('results.xlsx');
    Route::get('results/export.pdf', [ResultsController::class, 'pdf'])->name('results.pdf');
    Route::middleware(['can.global:manage-exam'])->group(function () {
        Route::post('results/publish', [ResultsController::class, 'publish'])->name('results.publish');
        Route::post('results/unpublish', [ResultsController::class, 'unpublish'])->name('results.unpublish');
        Route::post('results/medals', [ResultsController::class, 'medals'])->name('results.medals');
    });

    Route::get('/submissionsf', [SubmissionsController::class, 'index'])->name('moderations.index');

    // Students
    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    // Adding and editing a student: the host, or the leader of that student's delegation (checked in the controller).
    Route::middleware(['can:manage-students'])->group(function () {
        Route::get('/students/create', [StudentController::class, 'create'])->name('student.create');
        Route::post('/students', [StudentController::class, 'store'])->name('student.store');
        Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
        Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
    });
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show')->middleware('auth');
    Route::middleware(['can.global:manage-exam'])->group(function () {
        Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
    });

    // AI comment categorisation
    Route::post('/comments/categorize/{question_id}', [CommentsController::class, 'categorize'])->name('comments.categorize')->middleware('can.global:manage-polls');

    // PDF GENERATION
    Route::get('/pdfs/{filename}', function ($filename) {
        // Only master question and header/footer PDFs are shared; translation drafts live on a private disk.
        // Resolve the path and refuse anything outside those folders (blocks ../ traversal).
        // The folder is taken from the resolved path, so questions/../questions_translated cannot slip past the check.
        $base = realpath(public_path('pdfs'));
        $filePath = realpath($base.DIRECTORY_SEPARATOR.urldecode($filename));

        if ($base === false || $filePath === false || ! str_starts_with($filePath, $base.DIRECTORY_SEPARATOR) || ! is_file($filePath)) {
            abort(404, 'File not found.');
        }
        $folder = strtok(substr($filePath, strlen($base) + 1), DIRECTORY_SEPARATOR);
        abort_unless(in_array($folder, ['questions', 'additions'], true), 404, 'File not found.');
        // A question PDF of a delegation's own section is for that delegation and the host only.
        if ($folder === 'questions' && preg_match('/^question_(\d+)\.pdf$/', basename($filePath), $m)) {
            $section = Question::find((int) $m[1])?->section;
            abort_if($section && ! $section->isDownloadableBy(auth()->user()), 404, 'File not found.');
        }

        return response()->file($filePath);
    })->where('filename', '.*');

    // Additions(Header)
    Route::middleware(['can.global:set-questions'])->group(function () {
        Route::get('/additions/header-editor', [AdditionController::class, 'editHeader'])->name('additions.headerEditor');
        Route::post('/additions/save-header', [AdditionController::class, 'saveHeader'])->name('header.save-header');
        Route::post('/additions/upload-header-image', [AdditionController::class, 'uploadHeaderImage'])->name('header.upload-image');
        // Rendering the PDF writes a file and the row's pdf_path, so it is a POST.
        Route::post('/additions/generate-header-pdf', [AdditionController::class, 'generateHeaderPDF'])->name('header.generate-pdf');
    });

    // Additions(Footer)
    Route::middleware(['can.global:set-questions'])->group(function () {
        Route::get('/additions/footer-editor', [AdditionController::class, 'editfooter'])->name('additions.footerEditor');
        Route::post('/additions/save-footer', [AdditionController::class, 'savefooter'])->name('footer.save-footer');
        Route::post('/additions/upload-footer-image', [AdditionController::class, 'uploadfooterImage'])->name('footer.upload-image');
        // Rendering the PDF writes a file and the row's pdf_path, so it is a POST.
        Route::post('/additions/generate-footer-pdf', [AdditionController::class, 'generatefooterPDF'])->name('footer.generate-pdf');
    });

    // Image Upload
    Route::post('/upload-image', [ImageUploadController::class, 'store'])->name('upload-image')->middleware('can:upload-images');
    Route::post('/ckeditor/upload', [ImageUploadController::class, 'store'])->name('ckeditor.upload')->middleware('can:upload-images');

    // Audit trail
    Route::get('/admin/audit', [AuditController::class, 'index'])->name('audit.index')->middleware('can.global:manage-users');
    Route::get('/admin/translations', [UiTranslationController::class, 'index'])->name('ui-translations.index')->middleware('can.global:manage-users');
    Route::post('/admin/translations', [UiTranslationController::class, 'update'])->name('ui-translations.update')->middleware('can.global:manage-users');
    Route::get('/audit/mine', [AuditController::class, 'mine'])->name('audit.mine');

    // Delegations
    Route::middleware(['can.global:manage-exam'])->group(function () {
        Route::get('/delegations/view', [UserController::class, 'delegationIndex'])->name('delegations.index');
        Route::get('/delegations/create', [UserController::class, 'createDelegation'])->name('delegations.create');
        Route::post('/delegations', [UserController::class, 'storeDelegation'])->name('delegations.store');
        Route::delete('/delegations/{delegation}', [UserController::class, 'destroyDelegation'])->name('delegations.destroy');
    });

}); // end auth group

// Security
Route::get('/unauthorized', function () {
    return view('errors.unauthorized');
})->name('unauthorized');

require __DIR__.'/auth.php';
