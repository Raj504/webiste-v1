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

                $blocks[] = ['type' => 'h2', 'content' => $this->inlineRuns(trim(substr($line, 3)))];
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
        // Drop the markers so none of them is counted as a word. A link
        // becomes the words a reader actually sees, not its address.
        $plain = preg_replace('/\[([^\]]+)\]\([^)\s]+\)/u', '$1', $body);
        $plain = str_replace(['## ', '- ', '***', '**', '*'], '', $plain ?? '');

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

    /**
     * Splits a line of writing into runs: the pieces of it that are styled
     * differently from each other.
     *
     * A run is a plain array:
     *
     *     ['text' => 'hello']
     *     ['text' => 'hello', 'bold' => true]
     *     ['text' => 'our pricing', 'href' => 'https://...']
     *
     * Three markers are understood, and nothing else:
     *
     *     **bold**   *italic*   [the words](https://the-address)
     *
     * A link whose address is not http, https or mailto is left alone as
     * ordinary text — "javascript:" and friends must never reach an href.
     * Marks inside a link's words are kept, and every run the link produces
     * carries the same address.
     *
     * This stays plain text throughout. It never builds HTML, which is what
     * lets the website render a post without trusting it.
     *
     * @return array<int, array<string, mixed>>
     */
    private function inlineRuns(string $text, ?string $href = null): array
    {
        $runs = [];

        // Bold first, so "**x**" is not read as an empty italic. Links are
        // only looked for at the top level: a link inside a link is not a
        // thing, and allowing it would let one address hide another.
        // Bold-and-italic first, then bold, then italic: "***x***" has to be
        // read whole, or the bold rule would take "**" and leave a stray "*".
        $pattern = $href === null
            ? '/\*\*\*(.+?)\*\*\*|\*\*(.+?)\*\*|\*(.+?)\*|\[([^\]]+)\]\(([^)\s]+)\)/u'
            : '/\*\*\*(.+?)\*\*\*|\*\*(.+?)\*\*|\*(.+?)\*/u';

        $offset = 0;

        while (preg_match($pattern, $text, $matches, PREG_OFFSET_CAPTURE, $offset)) {
            $wholeStart = $matches[0][1];

            // Whatever sat between the last marker and this one.
            if ($wholeStart > $offset) {
                $runs[] = $this->run(substr($text, $offset, $wholeStart - $offset), $href);
            }

            if ($this->matched($matches, 1)) {
                $runs[] = $this->run($matches[1][0], $href, true, true);
            } elseif ($this->matched($matches, 2)) {
                $runs[] = $this->run($matches[2][0], $href, true, false);
            } elseif ($this->matched($matches, 3)) {
                $runs[] = $this->run($matches[3][0], $href, false, true);
            } else {
                // A link. The words inside it may be bold or italic, so they
                // go through this same method, carrying the address down.
                $address = $matches[5][0];

                if ($this->addressIsSafe($address)) {
                    foreach ($this->inlineRuns($matches[4][0], $address) as $inner) {
                        $runs[] = $inner;
                    }
                } else {
                    // Not an address we will link to, so it is just writing.
                    $runs[] = $this->run($matches[0][0], $href);
                }
            }

            $offset = $wholeStart + strlen($matches[0][0]);
        }

        // Whatever is left after the last marker.
        if ($offset < strlen($text)) {
            $runs[] = $this->run(substr($text, $offset), $href);
        }

        // An empty line still has to be something.
        if (empty($runs)) {
            $runs[] = ['text' => ''];
        }

        return $runs;
    }

    /**
     * True when the given group took part in the match. An unmatched group
     * is reported at offset -1.
     *
     * @param array<int, array{0: string, 1: int}> $matches
     */
    private function matched(array $matches, int $group): bool
    {
        return isset($matches[$group]) && $matches[$group][1] !== -1;
    }

    /**
     * One run, with only the keys it actually needs.
     *
     * @return array<string, mixed>
     */
    private function run(string $text, ?string $href, bool $bold = false, bool $italic = false): array
    {
        $run = ['text' => $text];

        if ($bold) {
            $run['bold'] = true;
        }

        if ($italic) {
            $run['italic'] = true;
        }

        if ($href !== null) {
            $run['href'] = $href;
        }

        return $run;
    }

    /**
     * Whether an address is one we are willing to put in a link.
     *
     * Anything else — "javascript:", "data:", a bare word — is refused and
     * the whole link is kept as writing instead.
     */
    private function addressIsSafe(string $address): bool
    {
        $lower = strtolower($address);

        return Str::startsWith($lower, ['https://', 'http://', 'mailto:']);
    }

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

        $blocks[] = ['type' => 'p', 'content' => $this->inlineRuns(implode(' ', $paragraphLines))];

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

        $items = [];
        foreach ($listItems as $item) {
            $items[] = $this->inlineRuns($item);
        }

        $blocks[] = ['type' => 'ul', 'items' => $items];

        $listItems = [];
    }
}
