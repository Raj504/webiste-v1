<?php

namespace App\Models;

use App\Services\Content\RichDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A post on the public blog at /blog.
 *
 * Posts are written by us in the admin area; there is no author column
 * because there is only ever one author, the company.
 *
 * The body is stored as the editor's own document, as JSON, not as HTML.
 * The website builds its own markup from that document, so a post can only
 * ever produce the handful of tags we decided on - see RichDocument, which
 * is what decides that on the way in.
 */
class BlogPost extends Model
{
    /**
     * The topics the admin form offers. Shown in a dropdown so the same four
     * strings are used every time instead of free text that would make the
     * public filters useless.
     */
    public const TOPICS = ['City guide', 'Training', 'Gym owners', 'Pricing'];

    /**
     * An average reading speed, in words a minute. Used only to print
     * "4 min read", so it does not need to be exact.
     */
    private const WORDS_PER_MINUTE = 200;

    protected $fillable = [
        'slug',
        'title',
        'standfirst',
        'topic',
        'body',
        'reading_minutes',
        'published_at',
    ];

    protected $casts = [
        'reading_minutes' => 'integer',
        'published_at'    => 'datetime',
    ];

    // ── Scopes ────────────────────────────────────────────────────────────────

    /**
     * Only posts the public may see: published, and not dated in the future.
     *
     * The future check is what makes a post scheduled rather than live the
     * moment it is saved.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public function isPublished(): bool
    {
        return $this->published_at != null && $this->published_at <= now();
    }

    /**
     * The body as a document the website can render.
     *
     * The stored value is the editor's own document, so there is nothing to
     * parse here beyond reading the JSON. Image addresses are worked out
     * fresh, because only the path is stored.
     *
     * @return array<string, mixed>
     */
    public function bodyDocument(): array
    {
        return RichDocument::withImageUrls($this->bodyStored());
    }

    /**
     * The document exactly as it is stored, images still as bare paths.
     *
     * @return array<string, mixed>
     */
    public function bodyStored(): array
    {
        $decoded = json_decode($this->body ?? '', true);

        // A row written before this format existed, or one somebody edited by
        // hand, must not take a page down.
        return is_array($decoded) ? $decoded : RichDocument::emptyDocument();
    }

    /**
     * Whole minutes to read a post, worked out from its words.
     *
     * @param array<string, mixed> $document
     */
    public static function readingMinutesFor(array $document): int
    {
        $words = str_word_count(RichDocument::plainText($document));

        // Even a one-line post is "1 min", never "0 min".
        return max((int) ceil($words / self::WORDS_PER_MINUTE), 1);
    }

    public static function uniqueSlugFor(string $text, ?int $ignoreId = null): string
    {
        $base = Str::slug($text);

        if ($base === '') {
            $base = 'post';
        }

        $slug    = $base;
        $attempt = 1;

        while (self::slugTaken($slug, $ignoreId)) {
            $attempt++;
            $slug = $base . '-' . $attempt;
        }

        return $slug;
    }

    // ── Private ───────────────────────────────────────────────────────────────





    private static function slugTaken(string $slug, ?int $ignoreId): bool
    {
        $query = self::where('slug', $slug);

        if ($ignoreId != null) {
            $query->where('id', '!=', $ignoreId);
        }

        return $query->exists();
    }


}
