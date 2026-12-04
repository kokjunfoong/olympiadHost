<?php

namespace App\Http\Controllers;

use App\Models\Section;
use App\Models\Translation;
use App\Support\Audit;
use App\Support\Permissions;
use Illuminate\Http\Request;

class SectionController extends Controller
{
    public function index()
    {
        $sections = Section::visibleTo(auth()->user())->get();

        return view('livewire.index', compact('sections'));
    }

    public function dashboard()
    {
        $sections = Section::visibleTo(auth()->user())->get();
        $user = auth()->user();
        // Every delegation's status for a global manage-exam; an admin of one delegation sees only theirs.
        $managed = collect($user->permissionMap())
            ->filter(fn ($perms, $id) => (int) $id !== Permissions::GLOBAL_TEAM && isset($perms['manage-exam']))
            ->keys()->map(fn ($id) => (int) $id)->all();
        $translationStatus = $user->isGloballyGranted('manage-exam') || $managed !== []
            ? Translation::with('delegation')->withCount('finalisations')
                ->when(! $user->isGloballyGranted('manage-exam'), fn ($q) => $q->whereIn('delegation_id', $managed))
                ->orderBy('delegation_id')->orderBy('language')->get()
            : collect();

        return view('dashboard', compact('sections', 'translationStatus'));
    }

    public function show(Section $section)
    {
        // Load the questions related to the section
        $questions = $section->questions()->orderBy('created_at', 'asc')->get();
        $canAuthor = $section->canBeAuthoredBy(auth()->user());

        return view('sections.show', compact('section', 'questions', 'canAuthor'));
    }

    public function create()
    {
        return view('create');
    }

    public function delete($sectionId)
    {
        $section = Section::findOrFail($sectionId);

        // Delete comments associated with questions in the section
        $section->questions()->each(function ($question) {
            $question->comments()->delete();
            $question->translations()->delete();
        });

        // Delete questions belonging to the section
        $section->questions()->delete();

        $section->frontPages()->delete();

        // Delete the section itself
        $section->delete();
        Audit::record('section.delete', 'section', $section->id, $section->owner_delegation_id, ['title' => $section->title]);

        return redirect()->route('dashboard')->with('success', __('sections.section_deleted_successfully'));
    }

    public function store(Request $request)
    {
        // Validate the request data
        $validatedData = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string',
        ]);

        // The host writes the official exam; a leader (demo flag) writes for their own delegation.
        $owner = $request->user()->isGloballyGranted('set-questions') ? null : Section::authoringDelegationFor($request->user());
        $section = Section::create([
            'title' => $validatedData['title'],
            'description' => $validatedData['description'],
            'owner_delegation_id' => $owner,
        ]);
        Audit::record('section.create', 'section', $section->id, $owner, null, ['title' => $section->title]);

        if ($owner !== null) {
            return redirect()->route('sections.show', $section)->with('success', __('sections.section_created_only_your_delegation'));
        }

        // Redirect back to the section creation page with a success message
        return redirect()->route('dashboard')->with('success', __('sections.section_created_successfully'));
    }

    public function update(Request $request, Section $section)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'required|string|max:5000',
        ]);
        $before = $section->only(['title', 'description']);
        $section->update($validated);
        Audit::record('section.update', 'section', $section->id, $section->owner_delegation_id, $before, $section->only(['title', 'description']));

        return redirect()->route('sections.show', $section)->with('success', __('sections.section_updated'));
    }

    /** Sets the Shared switch: shared sections' master and translation PDFs are downloadable by every signed-in user. */
    public function share(Request $request, Section $section)
    {
        $shared = $request->validate(['shared' => 'required|boolean'])['shared'];
        $before = $section->is_shared;
        $section->is_shared = (bool) $shared;
        $section->save();
        Audit::record('section.share', 'section', $section->id, $section->owner_delegation_id, ['is_shared' => $before], ['is_shared' => $section->is_shared]);

        return redirect()->route('sections.show', $section)->with('success', __($section->is_shared ? 'sections.section_shared' : 'sections.section_unshared'));
    }
}
