<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A post on the public blog at /blog.
 *
 * Posts are written by us in the admin area; there is no author column
 * because there is only ever one author, the company.
 *
 * The body is stored as the plain text somebody typed, not as HTML. It is
 * turned into blocks when the API reads it, which means a post can never put
 * markup on the website even if whoever wrote it pastes some in.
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
     * The body, split into the blocks the website renders.
     *
     * The format is deliberately tiny, and the admin form says so next to the
     * box:
     *
     *   - a line starting with "## " is a heading
     *   - a line starting with "- " is a list item, and neighbouring ones join
     *     into a single list
     *   - anything else is a paragraph, and a blank line starts a new one
     *
     * Everything is returned as plain text. Nothing here produces HTML.
     *
     * @return array<int, array<string, mixed>>
     */
    public function bodyBlocks(): array
    {
        $blocks = [];

        // Paragraph lines waiting to be joined, and list items waiting to be
        // closed. Only one of the two is ever filling at a time.
        $paragraphLines = [];
        $listItems      = [];

        // Normalise Windows line endings first, so splitting on "\n" is safe.
        $lines = explode("\n", str_replace("\r\n", "\n", $this->body ?? ''));

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                $this->flushParagraph($blocks, $paragraphLines);
                $this->flushList($blocks, $listItems);
                continue;
            }

            if (Str::startsWith($line, '## ')) {
                $this->flushParagraph($blocks, $paragraphLines);
                $this->flushList($blocks, $listItems);

                $blocks[] = ['type' => 'h2', 'text' => trim(substr($line, 3))];
                continue;
            }

            if (Str::startsWith($line, '- ')) {
                $this->flushParagraph($blocks, $paragraphLines);

                $listItems[] = trim(substr($line, 2));
                continue;
            }

            // An ordinary line of a paragraph.
            $this->flushList($blocks, $listItems);
            $paragraphLines[] = $line;
        }

        // Whatever was still open when the text ran out.
        $this->flushParagraph($blocks, $paragraphLines);
        $this->flushList($blocks, $listItems);

        return $blocks;
    }

    /**
     * How many minutes the given body takes to read, at least 1.
     *
     * Static because the controller calls it before the model is saved, to
     * work out what to store.
     */
    public static function readingMinutesFor(string $body): int
    {
        // Drop the few bits of markup so "##" is not counted as a word.
        $plain = str_replace(['## ', '- '], '', $body);

        $words = str_word_count(strip_tags($plain));

        $minutes = (int) ceil($words / self::WORDS_PER_MINUTE);

        return max($minutes, 1);
    }

    /**
     * A slug for the given title that no other post is using.
     *
     * Adds -2, -3 and so on until it finds a free one. $ignoreId lets an edit
     * keep its own slug instead of bumping it every time the post is saved.
     */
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

    /**
     * Turns the paragraph lines collected so far into one block and empties
     * them. Does nothing when there are none.
     *
     * @param array<int, array<string, mixed>> $blocks
     * @param array<int, string>               $paragraphLines
     */
    private function flushParagraph(array &$blocks, array &$paragraphLines): void
    {
        if (empty($paragraphLines)) {
            return;
        }

        $blocks[] = ['type' => 'p', 'text' => implode(' ', $paragraphLines)];

        $paragraphLines = [];
    }

    /**
     * Same for list items.
     *
     * @param array<int, array<string, mixed>> $blocks
     * @param array<int, string>               $listItems
     */
    private function flushList(array &$blocks, array &$listItems): void
    {
        if (empty($listItems)) {
            return;
        }

        $blocks[] = ['type' => 'ul', 'items' => $listItems];

        $listItems = [];
    }
}
