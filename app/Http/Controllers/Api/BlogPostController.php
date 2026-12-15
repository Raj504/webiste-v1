<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use Illuminate\Http\JsonResponse;

/**
 * The public blog, for the website at /blog.
 *
 * Public on purpose — no auth. Read-only: nothing here writes to the database.
 * Posts are written in the admin area by App\Http\Controllers\Admin\
 * BlogPostController.
 *
 * Drafts never leave this class. Both endpoints go through the `published`
 * scope, so a post that is unfinished or dated in the future cannot be read
 * even by somebody who guesses its slug.
 */
class BlogPostController extends Controller
{
    /**
     * How many other posts the foot of an article suggests.
     */
    private const RELATED_LIMIT = 2;

    /**
     * GET /api/blog-posts
     *
     * Every published post, newest first, without its body. The index only
     * prints titles and standfirsts, and the bodies would be the largest part
     * of the response by far.
     */
    public function index(): JsonResponse
    {
        $posts = BlogPost::published()
            ->orderByDesc('published_at')
            ->get(['id', 'slug', 'title', 'standfirst', 'topic', 'reading_minutes', 'published_at']);

        $list = [];
        foreach ($posts as $post) {
            $list[] = $this->summary($post);
        }

        return ApiResponse::ok('blog_posts_fetched', 'Blog posts fetched.', [
            'posts' => $list,
        ]);
    }

    /**
     * GET /api/blog-posts/{slug}
     *
     * One post, with its body already split into the blocks the website
     * renders, plus a couple of others to read next.
     *
     * An unknown or unpublished slug gets a 404 rather than an empty post, so
     * the website can show its own not-found page.
     */
    public function show(string $slug): JsonResponse
    {
        $post = BlogPost::published()->where('slug', $slug)->first();

        if ($post == null) {
            // badRequest, not a 404, because that is what every other public
            // endpoint here answers for a thing that is not there — see
            // ReviewController and GymController. The website turns this into
            // its own not-found page either way.
            return ApiResponse::badRequest('blog_post_not_found', 'No such post.');
        }

        // The newest other posts. One query, and it never loads the article
        // bodies it does not need.
        $related = BlogPost::published()
            ->where('id', '!=', $post->id)
            ->orderByDesc('published_at')
            ->limit(self::RELATED_LIMIT)
            ->get(['id', 'slug', 'title', 'standfirst', 'topic', 'reading_minutes', 'published_at']);

        $relatedList = [];
        foreach ($related as $other) {
            $relatedList[] = $this->summary($other);
        }

        return ApiResponse::ok('blog_post_fetched', 'Blog post fetched.', [
            'post' => $this->summary($post) + [
                // Blocks, not HTML. Whatever was typed in the admin form is
                // plain text here, so a post can never put markup on the page.
                'body' => $post->bodyBlocks(),
            ],
            'related' => $relatedList,
        ]);
    }

    // ── Private ───────────────────────────────────────────────────────────────

    /**
     * What a post looks like in a list: everything except the article itself.
     *
     * @return array<string, mixed>
     */
    private function summary(BlogPost $post): array
    {
        return [
            'slug'             => $post->slug,
            'title'            => $post->title,
            'standfirst'       => $post->standfirst,
            'topic'            => $post->topic,
            'reading_minutes'  => (int) $post->reading_minutes,
            // ISO 8601, so the website can format the date in its own way.
            'published_at'     => $post->published_at->toIso8601String(),
        ];
    }
}
