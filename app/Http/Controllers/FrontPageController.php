<?php

namespace App\Http\Controllers;

use App\Models\Section;
use App\Models\SectionFrontPage;
use App\Support\Audit;
use App\Support\RichText;
use Illuminate\Http\Request;

/** Authoring of a section's front pages; the section.author middleware has already checked the section. */
class FrontPageController extends Controller
{
    public function create(Section $section)
    {
        return view('sections.front-page-form', ['section' => $section, 'page' => null]);
    }

    public function store(Request $request, Section $section)
    {
        $data = $this->validated($request);
        $page = $section->frontPages()->create($data + ['position' => (int) $section->frontPages()->max('position') + 1]);
        Audit::record('section.front_page.create', 'section', $section->id, $section->owner_delegation_id, null, ['page' => $page->id, 'title' => $page->title]);

        return redirect()->route('sections.show', $section)->with('success', __('sections.front_page_saved'));
    }

    public function edit(Section $section, SectionFrontPage $page)
    {
        $this->own($section, $page);

        return view('sections.front-page-form', compact('section', 'page'));
    }

    public function update(Request $request, Section $section, SectionFrontPage $page)
    {
        $this->own($section, $page);
        $before = $page->only(['title', 'content']);
        $page->update($this->validated($request));
        Audit::record('section.front_page.update', 'section', $section->id, $section->owner_delegation_id, $before + ['page' => $page->id], $page->only(['title', 'content']) + ['page' => $page->id]);

        return redirect()->route('sections.show', $section)->with('success', __('sections.front_page_saved'));
    }

    public function destroy(Section $section, SectionFrontPage $page)
    {
        $this->own($section, $page);
        $page->delete();
        Audit::record('section.front_page.delete', 'section', $section->id, $section->owner_delegation_id, ['page' => $page->id, 'title' => $page->title]);

        return redirect()->route('sections.show', $section)->with('success', __('sections.front_page_deleted'));
    }

    public function move(Request $request, Section $section, SectionFrontPage $page)
    {
        $this->own($section, $page);
        $direction = $request->validate(['direction' => 'required|in:up,down'])['direction'];
        $pages = $section->frontPages()->get()->values();
        $i = $pages->search(fn ($p) => $p->id === $page->id);
        $j = $direction === 'up' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < $pages->count()) {
            $order = $pages->pluck('id')->all();
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            foreach ($order as $position => $id) {
                SectionFrontPage::whereKey($id)->update(['position' => $position + 1]);
            }
            Audit::record('section.front_page.move', 'section', $section->id, $section->owner_delegation_id, null, ['page' => $page->id, 'direction' => $direction]);
        }

        return redirect()->route('sections.show', $section);
    }

    private function own(Section $section, SectionFrontPage $page): void
    {
        abort_unless($page->section_id === $section->id, 404);
    }

    /** @return array{title: string, content: string|null} */
    private function validated(Request $request): array
    {
        $data = $request->validate(['title' => 'required|string|max:255', 'content' => 'nullable|string']);

        return ['title' => $data['title'], 'content' => RichText::clean($data['content'] ?? '')];
    }
}
