<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Services\Content\RichDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Writing and editing blog posts, for the internal admin area.
 *
 * This is the only place posts are created. The public side of the blog is
 * read-only: App\Http\Controllers\Api\BlogPostController serves what is
 * published here to the website.
 *
 * A post starts as a draft. Nothing is on the website until somebody presses
 * Publish, so a half-written post is safe to save.
 */
class BlogPostController extends Controller
{
    /**
     * GET /admin/blog
     *
     * Every post, newest first, drafts included. There will only ever be a few
     * hundred of these, but it is paginated anyway so the page cannot grow
     * without limit.
     */
    public function index(): View
    {
        $posts = BlogPost::orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(50);

        $publishedCount = BlogPost::published()->count();
        $draftCount     = BlogPost::whereNull('published_at')->count();

        return view('admin.blog.index', compact('posts', 'publishedCount', 'draftCount'));
    }

    /**
     * GET /admin/blog/create
     */
    public function create(): View
    {
        return view('admin.blog.form', [
            'post'     => new BlogPost(),
            'topics'   => BlogPost::TOPICS,
            'document' => RichDocument::emptyDocument(),
        ]);
    }

    /**
     * POST /admin/blog
     *
     * Saves a new post as a draft. Publishing is a separate button, so writing
     * and going live are never the same keystroke.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatePost($request);
        $document  = $this->documentFrom($validated['body']);

        $post = BlogPost::create([
            'slug'            => BlogPost::uniqueSlugFor($this->slugSource($validated)),
            'title'           => $validated['title'],
            'standfirst'      => $validated['standfirst'],
            'topic'           => $validated['topic'],
            'body'            => json_encode($document),
            'reading_minutes' => BlogPost::readingMinutesFor($document),
            // Always a draft to begin with.
            'published_at'    => null,
        ]);

        return redirect()
            ->route('admin.blog.edit', $post)
            ->with('status', 'Draft saved. Press Publish when it is ready to go on the website.');
    }

    /**
     * GET /admin/blog/{post}/edit
     */
    public function edit(BlogPost $post): View
    {
        return view('admin.blog.form', [
            'post'   => $post,
            'topics' => BlogPost::TOPICS,
            // Addresses added, because the editor has to show the pictures
            // and only their paths are stored.
            'document' => $post->bodyDocument(),
        ]);
    }

    /**
     * POST /admin/blog/{post}
     *
     * Saves changes. Whether the post is published is not touched here — that
     * is the Publish button's job.
     */
    public function update(Request $request, BlogPost $post): RedirectResponse
    {
        $validated = $this->validatePost($request);
        $document  = $this->documentFrom($validated['body']);

        // The slug box is allowed to be blank, which means "work one out from
        // the title". Passing the post's own id keeps an unchanged slug as it
        // is instead of turning it into my-post-2 on every save.
        $slug = BlogPost::uniqueSlugFor($this->slugSource($validated), $post->id);

        $post->update([
            'slug'            => $slug,
            'title'           => $validated['title'],
            'standfirst'      => $validated['standfirst'],
            'topic'           => $validated['topic'],
            'body'            => json_encode($document),
            'reading_minutes' => BlogPost::readingMinutesFor($document),
        ]);

        $message = $post->isPublished()
            ? 'Saved. The post is live, so the change is on the website now.'
            : 'Draft saved.';

        return redirect()
            ->route('admin.blog.edit', $post)
            ->with('status', $message);
    }

    /**
     * POST /admin/blog/{post}/publish
     *
     * Puts a draft on the website, or takes a published post back off it.
     *
     * Unpublishing keeps the row and only clears the date, so nothing is lost
     * and the post can go back up unchanged.
     */
    public function togglePublished(BlogPost $post): RedirectResponse
    {
        if ($post->isPublished()) {
            $post->update(['published_at' => null]);

            $message = 'Taken off the website. It is a draft again.';
        } else {
            $post->update(['published_at' => now()]);

            $message = 'Published. It is on the website at /blog/' . $post->slug . ' now.';
        }

        return redirect()
            ->route('admin.blog.edit', $post)
            ->with('status', $message);
    }

    /**
     * POST /admin/blog/{post}/delete
     *
     * Deletes the post for good. The form that posts here asks the browser to
     * confirm first, because there is no undo and no trash to fish it out of.
     */
    public function destroy(BlogPost $post): RedirectResponse
    {
        $title = $post->title;

        $post->delete();

        return redirect()
            ->route('admin.blog')
            ->with('status', 'Deleted "' . $title . '".');
    }

    // ── Private ───────────────────────────────────────────────────────────────

    /**
     * The text a slug is built from: what was typed in the slug box, or the
     * title when that box was left empty.
     *
     * The key can be missing altogether rather than empty, because a rule of
     * `nullable` leaves an absent field out of the validated data, so this
     * checks for both.
     *
     * @param array<string, string> $validated
     */
    private function slugSource(array $validated): string
    {
        $typed = $validated['slug'] ?? '';

        return $typed !== '' ? $typed : $validated['title'];
    }

    /**
     * The rules both store and update use.
     *
     * The slug is optional: left blank, one is built from the title. When it
     * is filled in, it has to look like a slug, because it ends up in a URL.
     *
     * @return array<string, string>
     */
    /**
     * The document the form sent, rebuilt from only what a post may contain.
     *
     * The editor posts its document as JSON in a hidden field. Everything in
     * it is checked here rather than trusted: the editor runs in a browser,
     * and a browser is not where a security decision belongs.
     *
     * @return array<string, mixed>
     */
    private function documentFrom(string $json): array
    {
        return RichDocument::sanitise(json_decode($json, true));
    }

    private function validatePost(Request $request): array
    {
        return $request->validate([
            'title'      => ['required', 'string', 'max:200'],
            'standfirst' => ['required', 'string', 'max:300'],
            'topic'      => ['required', 'in:' . implode(',', BlogPost::TOPICS)],
            'body'       => ['required', 'string'],
            'slug'       => ['nullable', 'string', 'max:180', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
        ], [
            'slug.regex' => 'The slug may only hold lowercase letters, numbers and single hyphens.',
        ]);
    }
}
