<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AboutSection;
use App\Services\Content\RichDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The prose on the About page.
 *
 * Each section is a heading and a piece of writing, and they are read in the
 * order shown here. Saving one changes the website on its next refresh -
 * there is no draft state, because a section nobody can see is a section to
 * forget about.
 */
class AboutSectionController extends Controller
{
    public function index(): View
    {
        return view('admin.about.index', [
            'sections' => AboutSection::inOrder(),
        ]);
    }

    public function create(): View
    {
        return view('admin.about.form', [
            'section'  => new AboutSection(),
            'document' => RichDocument::emptyDocument(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateSection($request);

        $section = AboutSection::create([
            'heading'    => $validated['heading'],
            'body'       => json_encode($this->documentFrom($validated['body'])),
            'sort_order' => AboutSection::nextSortOrder(),
        ]);

        return redirect()
            ->route('admin.about.edit', $section)
            ->with('status', 'Section added. It is on the website now.');
    }

    public function edit(AboutSection $section): View
    {
        return view('admin.about.form', [
            'section' => $section,
            // Addresses added, because the editor has to show the pictures
            // and only their paths are stored.
            'document' => $section->bodyDocument(),
        ]);
    }

    public function update(Request $request, AboutSection $section): RedirectResponse
    {
        $validated = $this->validateSection($request);

        $section->update([
            'heading' => $validated['heading'],
            'body'    => json_encode($this->documentFrom($validated['body'])),
        ]);

        return redirect()
            ->route('admin.about.edit', $section)
            ->with('status', 'Saved. The website shows it on its next refresh.');
    }

    /**
     * Swaps a section with the one above or below it.
     *
     * Two rows change places, so the numbers stay whatever they already were
     * rather than every row being renumbered. A table this small could be
     * renumbered each time, but swapping is one fewer thing to get wrong.
     */
    public function move(Request $request, AboutSection $section): RedirectResponse
    {
        $direction = $request->input('direction');

        $neighbour = $direction === 'up'
            ? $this->sectionAbove($section)
            : $this->sectionBelow($section);

        // Already at the end it was heading for.
        if ($neighbour == null) {
            return redirect()->route('admin.about');
        }

        $theirs = $neighbour->sort_order;
        $mine   = $section->sort_order;

        // Equal numbers would leave the order to the id tiebreak and the
        // swap would appear to do nothing, so one of them has to move past.
        if ($theirs === $mine) {
            $theirs = $direction === 'up' ? $mine - 1 : $mine + 1;
        }

        $neighbour->update(['sort_order' => $mine]);
        $section->update(['sort_order' => $theirs]);

        return redirect()->route('admin.about');
    }

    public function destroy(AboutSection $section): RedirectResponse
    {
        $heading = $section->heading;
        $section->delete();

        return redirect()
            ->route('admin.about')
            ->with('status', '"' . $heading . '" deleted.');
    }

    // ── Private ───────────────────────────────────────────────────────────────

    private function sectionAbove(AboutSection $section): ?AboutSection
    {
        return AboutSection::where('sort_order', '<=', $section->sort_order)
            ->where('id', '!=', $section->id)
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->first();
    }

    private function sectionBelow(AboutSection $section): ?AboutSection
    {
        return AboutSection::where('sort_order', '>=', $section->sort_order)
            ->where('id', '!=', $section->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    /**
     * The document the form sent, rebuilt from only what it may contain.
     *
     * Checked here rather than trusted: the editor runs in a browser, and a
     * browser is not where a security decision belongs.
     *
     * @return array<string, mixed>
     */
    private function documentFrom(string $json): array
    {
        return RichDocument::sanitise(json_decode($json, true));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSection(Request $request): array
    {
        return $request->validate([
            'heading' => ['required', 'string', 'max:200'],
            'body'    => ['required', 'string'],
        ]);
    }
}
