<?php

namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\GlossaryTerm;
use App\Models\Translation;
use App\Models\User;
use App\Support\Audit;
use App\Support\DownloadName;
use App\Support\Glossary\GlossaryCsv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class GlossaryController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $this->user($request);
        $languages = $this->languages($user);
        $language = trim((string) $request->query('language', ''));
        if ($language === '' && $languages->isNotEmpty()) {
            return redirect()->route('glossary.index', ['language' => $languages->first()]);
        }
        if ($language !== '') {
            $this->assertLanguage($user, $language);
        }

        return view('glossary.index', [
            'language' => $language,
            'languages' => $languages,
            'terms' => $language === '' ? collect() : $this->termQuery($user, $language)->paginate(100)->withQueryString(),
            'canSite' => $user->isGloballyGranted('manage-exam'),
            'delegations' => $this->translatableDelegations($user),
            'editId' => (int) $request->query('edit', 0),
        ]);
    }

    public function export(Request $request): Response
    {
        $user = $this->user($request);
        $language = trim((string) $request->query('language', ''));
        $this->assertLanguage($user, $language);

        return response(GlossaryCsv::render($this->terms($user, $language)), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.DownloadName::make([$language, 'glossary'], 'csv').'"',
        ]);
    }

    public function store(Request $request, int $delegation): RedirectResponse
    {
        return $this->storeFor($request, $delegation);
    }

    public function update(Request $request, int $delegation, int $id): RedirectResponse
    {
        return $this->updateFor($request, $delegation, $id);
    }

    public function destroy(Request $request, int $delegation, int $id): RedirectResponse
    {
        return $this->destroyFor($request, $delegation, $id);
    }

    public function import(Request $request, int $delegation): RedirectResponse
    {
        return $this->importFor($request, $delegation);
    }

    public function storeSite(Request $request): RedirectResponse
    {
        return $this->storeFor($request, null);
    }

    public function updateSite(Request $request, int $id): RedirectResponse
    {
        return $this->updateFor($request, null, $id);
    }

    public function destroySite(Request $request, int $id): RedirectResponse
    {
        return $this->destroyFor($request, null, $id);
    }

    public function importSite(Request $request): RedirectResponse
    {
        return $this->importFor($request, null);
    }

    private function storeFor(Request $request, ?int $delegationId): RedirectResponse
    {
        $user = $this->authorizeScope($request, $delegationId);
        $data = $this->termData($request);
        $this->assertLanguage($user, $data['language']);
        if ($this->findExisting($data['language'], $delegationId, $data['english_term']) !== null) {
            return back()->withInput()->withErrors(['english_term' => __('translation.glossary_exists')]);
        }

        try {
            DB::transaction(function () use ($data, $delegationId) {
                $term = GlossaryTerm::create($data + ['delegation_id' => $delegationId]);
                $this->auditTerm('glossary.create', $term, $delegationId);
            });
        } catch (QueryException) {
            return back()->withInput()->withErrors(['english_term' => __('translation.glossary_exists')]);
        }

        return $this->back($data['language'], __('translation.glossary_saved'));
    }

    private function updateFor(Request $request, ?int $delegationId, int $id): RedirectResponse
    {
        $user = $this->authorizeScope($request, $delegationId);
        $term = $this->termFor($delegationId, $id);
        $data = $this->termData($request);
        $this->assertLanguage($user, $data['language']);
        abort_unless($data['language'] === $term->language, 404);
        if ($this->findExisting($term->language, $delegationId, $data['english_term'], $term->id) !== null) {
            return back()->withInput()->withErrors(['english_term' => __('translation.glossary_exists')]);
        }

        $before = $this->termSnapshot($term);
        try {
            DB::transaction(function () use ($term, $data, $delegationId, $before) {
                $term->update([
                    'english_term' => $data['english_term'],
                    'translated_term' => $data['translated_term'],
                    'note' => $data['note'],
                ]);
                $this->auditTerm('glossary.update', $term, $delegationId, $before);
            });
        } catch (QueryException) {
            return back()->withInput()->withErrors(['english_term' => __('translation.glossary_exists')]);
        }

        return $this->back($term->language, __('translation.glossary_saved'));
    }

    private function destroyFor(Request $request, ?int $delegationId, int $id): RedirectResponse
    {
        $this->authorizeScope($request, $delegationId);
        $term = $this->termFor($delegationId, $id);
        $language = $term->language;
        $before = $this->termSnapshot($term);
        DB::transaction(function () use ($term, $delegationId, $before) {
            $term->delete();
            $this->auditTerm('glossary.delete', $term, $delegationId, $before, false);
        });

        return $this->back($language, __('translation.glossary_deleted'));
    }

    private function importFor(Request $request, ?int $delegationId): RedirectResponse
    {
        $user = $this->authorizeScope($request, $delegationId);
        $data = $request->validate([
            'language' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:'.(int) (GlossaryCsv::MAX_BYTES / 1024)],
        ]);
        $language = trim($data['language']);
        $this->assertLanguage($user, $language);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => __('translation.glossary_csv_unreadable')]);
        }
        $rows = GlossaryCsv::rows($file);

        try {
            DB::transaction(function () use ($rows, $language, $delegationId) {
                foreach ($rows as $row) {
                    $existing = $this->findExisting($language, $delegationId, $row['english_term']);
                    if ($existing) {
                        $before = $this->termSnapshot($existing);
                        $existing->update([
                            'english_term' => $row['english_term'],
                            'translated_term' => $row['translated_term'],
                            'note' => $row['note'],
                        ]);
                        $this->auditTerm('glossary.update', $existing, $delegationId, $before);
                    } else {
                        $created = GlossaryTerm::create($row + ['language' => $language, 'delegation_id' => $delegationId]);
                        $this->auditTerm('glossary.create', $created, $delegationId);
                    }
                }
            });
        } catch (QueryException) {
            return back()->withInput()->withErrors(['file' => __('translation.glossary_exists')]);
        }

        return $this->back($language, __('translation.glossary_imported', ['count' => count($rows)]));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Site-wide rows are tournament-wide (manage-exam). A delegation row needs translate on that delegation. */
    private function authorizeScope(Request $request, ?int $delegationId): User
    {
        $user = $this->user($request);
        if ($delegationId === null) {
            abort_unless($user->isGloballyGranted('manage-exam'), 403);
        } else {
            abort_unless(Delegation::query()->whereKey($delegationId)->exists(), 404);
            abort_unless($user->can('translate', $delegationId), 403);
        }

        return $user;
    }

    private function assertLanguage(User $user, string $language): void
    {
        abort_unless($language !== '' && $this->languages($user)->contains($language), 404);
    }

    /** @return array{language: string, english_term: string, translated_term: string, note: ?string} */
    private function termData(Request $request): array
    {
        $data = $request->validate([
            'language' => ['required', 'string', 'max:255'],
            'english_term' => ['required', 'string', 'max:255'],
            'translated_term' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $english = trim($data['english_term']);
        $translated = trim($data['translated_term']);
        $note = trim((string) ($data['note'] ?? ''));
        if ($english === '' || $translated === '') {
            throw ValidationException::withMessages(['english_term' => __('translation.glossary_csv_empty_term')]);
        }

        return [
            'language' => trim($data['language']),
            'english_term' => $english,
            'translated_term' => $translated,
            'note' => $note === '' ? null : $note,
        ];
    }

    private function findExisting(string $language, ?int $delegationId, string $english, ?int $ignoreId = null): ?GlossaryTerm
    {
        $query = GlossaryTerm::query()
            ->where('language', $language)
            ->where('english_norm', mb_strtolower(trim($english), 'UTF-8'));
        $delegationId === null ? $query->whereNull('delegation_id') : $query->where('delegation_id', $delegationId);
        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        return $query->first();
    }

    private function termFor(?int $delegationId, int $id): GlossaryTerm
    {
        $term = GlossaryTerm::query()->findOrFail($id);
        if ($delegationId === null) {
            abort_unless($term->delegation_id === null, 404);
        } else {
            abort_unless((int) $term->delegation_id === $delegationId, 404);
        }

        return $term;
    }

    /** @return Collection<int, string> */
    private function languages(User $user): Collection
    {
        return Translation::visibleTo($user)->select('language')->distinct()->orderBy('language')->pluck('language');
    }

    /** @return Builder<GlossaryTerm> */
    private function termQuery(User $user, string $language): Builder
    {
        $ids = $user->draftDelegationIds();

        return GlossaryTerm::query()
            ->with('delegation')
            ->where('language', $language)
            ->where(function ($query) use ($ids) {
                $query->whereNull('delegation_id');
                if ($ids === null) {
                    $query->orWhereNotNull('delegation_id');
                } elseif ($ids !== []) {
                    $query->orWhereIn('delegation_id', $ids);
                }
            })
            ->orderBy('english_term')
            ->orderBy('id');
    }

    /** @return Collection<int, GlossaryTerm> */
    private function terms(User $user, string $language): Collection
    {
        return $this->termQuery($user, $language)->get();
    }

    /** @return array{language: string, english_term: string, translated_term: string, note: ?string, delegation_id: ?int} */
    private function termSnapshot(GlossaryTerm $term): array
    {
        return [
            'language' => $term->language,
            'english_term' => $term->english_term,
            'translated_term' => $term->translated_term,
            'note' => $term->note,
            'delegation_id' => $term->delegation_id,
        ];
    }

    /** @param  array{language: string, english_term: string, translated_term: string, note: ?string, delegation_id: ?int}|null  $before */
    private function auditTerm(string $action, GlossaryTerm $term, ?int $delegationId, ?array $before = null, bool $after = true): void
    {
        Audit::record($action, 'glossary_term', $term->id, $delegationId, $before, $after ? $this->termSnapshot($term) : null);
    }

    /** @return Collection<int, Delegation> */
    private function translatableDelegations(User $user): Collection
    {
        $ids = $user->draftDelegationIds();
        $query = Delegation::query()->orderBy('name');
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query->get()->filter(fn (Delegation $delegation): bool => $user->can('translate', $delegation))->values();
    }

    private function back(string $language, string $message): RedirectResponse
    {
        return redirect()->route('glossary.index', ['language' => $language])->with('success', $message);
    }
}
