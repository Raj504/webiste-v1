<?php

namespace App\Services\Content;

use App\Models\GymImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A piece of writing somebody typed in the admin panel: a blog post, a
 * section of the About page, anything else that follows.
 *
 * It is stored as the editor's own document: a tree of nodes, as JSON.
 * It is never stored as HTML. That is the whole safety story - the website
 * builds its own markup from this tree, so the writing can only ever produce
 * the handful of tags we decided on, whatever somebody puts in the box.
 *
 * sanitise() is where that promise is kept. It rebuilds the tree from
 * scratch, copying across only the node types, mark types and attributes
 * listed below. Anything else is dropped without comment. The editor in the
 * admin panel does its own checking, but that runs in a browser and a browser
 * can be bypassed with one curl command, so this class never trusts it.
 */
class RichDocument
{
    /** Where images typed into any of it are kept on the disk. */
    public const IMAGE_FOLDER = 'content-images';

    /** How large one image may be, in kilobytes. */
    public const MAX_IMAGE_KB = 4096;

    /** Headings the writing may use. The page's own <h1> is its title. */
    private const HEADING_LEVELS = [2, 3];

    private const ALIGNMENTS = ['left', 'center', 'right', 'justify'];

    /** Addresses we are willing to write into a link. */
    private const SAFE_LINK_SCHEMES = ['https://', 'http://', 'mailto:'];

    /** Node types the writing may contain, and nothing else. */
    private const ALLOWED_NODES = [
        'paragraph',
        'heading',
        'text',
        'bulletList',
        'orderedList',
        'listItem',
        'blockquote',
        'image',
        'hardBreak',
    ];

    /** Mark types (the styling on a piece of text), and nothing else. */
    private const ALLOWED_MARKS = [
        'bold',
        'italic',
        'strike',
        'underline',
        'code',
        'highlight',
        'link',
        'superscript',
        'subscript',
    ];

    /**
     * A document rebuilt from only what is allowed.
     *
     * @param  mixed $raw  Whatever arrived from the form. Anything that is
     *                     not a document comes back as an empty one.
     * @return array<string, mixed>
     */
    public static function sanitise($raw): array
    {
        if (!is_array($raw) || ($raw['type'] ?? null) !== 'doc') {
            return self::emptyDocument();
        }

        $content = self::cleanChildren($raw['content'] ?? null);

        // A document with nothing in it is not valid for the editor, so an
        // empty post is one empty paragraph.
        if (empty($content)) {
            return self::emptyDocument();
        }

        return ['type' => 'doc', 'content' => $content];
    }

    /**
     * The same document with a usable `src` put on every image.
     *
     * Only the path is stored, never a full address, so that moving the
     * images to another disk later does not mean rewriting every post. The
     * address is worked out fresh each time the post is read - the same way
     * GymImage::url() does it for gym photos.
     *
     * @param  array<string, mixed> $document
     * @return array<string, mixed>
     */
    public static function withImageUrls(array $document): array
    {
        if (isset($document['content']) && is_array($document['content'])) {
            $document['content'] = array_map(
                [self::class, 'addUrlToNode'],
                $document['content']
            );
        }

        return $document;
    }

    /**
     * Every word in the document, as one string. Used for reading time.
     *
     * @param array<string, mixed> $document
     */
    public static function plainText(array $document): string
    {
        $words = [];

        self::collectText($document, $words);

        return implode(' ', $words);
    }

    /**
     * The address a stored image path is served from.
     *
     * Blog images sit on the same disk as gym photos, so switching
     * GYM_IMAGES_DISK to r2 moves both at once and there is only ever one
     * disk to configure on the server.
     */
    public static function imageUrl(string $path): string
    {
        $disk = GymImage::disk();

        // The local disk's configured URL is APP_URL, which is often stale.
        // asset() uses the host of the request being answered instead.
        if ($disk === 'public') {
            return asset('storage/' . $path);
        }

        return Storage::disk($disk)->url($path);
    }

    /** @return array<string, mixed> */
    public static function emptyDocument(): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph']]];
    }

    // ── Private ───────────────────────────────────────────────────────────────

    /**
     * A list of nodes, cleaned. Nodes that are not allowed disappear, and so
     * does everything inside them.
     *
     * @param  mixed $children
     * @return array<int, array<string, mixed>>
     */
    private static function cleanChildren($children): array
    {
        if (!is_array($children)) {
            return [];
        }

        $cleaned = [];

        foreach ($children as $child) {
            $node = self::cleanNode($child);

            if ($node !== null) {
                $cleaned[] = $node;
            }
        }

        return $cleaned;
    }

    /**
     * One node, cleaned, or null when it is not a node we keep.
     *
     * @param  mixed $node
     * @return array<string, mixed>|null
     */
    private static function cleanNode($node): ?array
    {
        if (!is_array($node)) {
            return null;
        }

        $type = $node['type'] ?? null;

        if (!is_string($type) || !in_array($type, self::ALLOWED_NODES, true)) {
            return null;
        }

        if ($type === 'text') {
            return self::cleanTextNode($node);
        }

        if ($type === 'image') {
            return self::cleanImageNode($node);
        }

        $clean = ['type' => $type];
        $attrs = self::cleanAttributes($type, $node['attrs'] ?? null);

        if (!empty($attrs)) {
            $clean['attrs'] = $attrs;
        }

        $content = self::cleanChildren($node['content'] ?? null);

        if (!empty($content)) {
            $clean['content'] = $content;
        }

        return $clean;
    }

    /**
     * A piece of text and the styling on it.
     *
     * @param  array<string, mixed> $node
     * @return array<string, mixed>|null
     */
    private static function cleanTextNode(array $node): ?array
    {
        $text = $node['text'] ?? null;

        // A text node holding an empty string is not valid, so it goes.
        if (!is_string($text) || $text === '') {
            return null;
        }

        $clean = ['type' => 'text', 'text' => $text];
        $marks = self::cleanMarks($node['marks'] ?? null);

        if (!empty($marks)) {
            $clean['marks'] = $marks;
        }

        return $clean;
    }

    /**
     * An image. Only the path is kept, and only when it looks like one of
     * ours - a file inside the blog images folder.
     *
     * @param  array<string, mixed> $node
     * @return array<string, mixed>|null
     */
    private static function cleanImageNode(array $node): ?array
    {
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        $path  = $attrs['path'] ?? null;

        if (!is_string($path) || !self::looksLikeOurImage($path)) {
            return null;
        }

        $clean = ['type' => 'image', 'attrs' => ['path' => $path]];

        $alt = $attrs['alt'] ?? null;
        if (is_string($alt) && $alt !== '') {
            $clean['attrs']['alt'] = Str::limit($alt, 200, '');
        }

        return $clean;
    }

    /**
     * Whether a stored path is one of our own uploads.
     *
     * The path is put straight into a URL later, so a value climbing out of
     * the folder, or one that is already a full address, must never be kept.
     */
    private static function looksLikeOurImage(string $path): bool
    {
        if (!Str::startsWith($path, self::IMAGE_FOLDER . '/')) {
            return false;
        }

        // ".." would walk out of the folder; a backslash does the same on
        // some disks; a colon would let "http:" or "javascript:" through.
        return !Str::contains($path, ['..', '\\', ':']);
    }

    /**
     * The styling on a piece of text, cleaned.
     *
     * @param  mixed $marks
     * @return array<int, array<string, mixed>>
     */
    private static function cleanMarks($marks): array
    {
        if (!is_array($marks)) {
            return [];
        }

        $cleaned = [];

        foreach ($marks as $mark) {
            if (!is_array($mark)) {
                continue;
            }

            $type = $mark['type'] ?? null;

            if (!is_string($type) || !in_array($type, self::ALLOWED_MARKS, true)) {
                continue;
            }

            if ($type !== 'link') {
                $cleaned[] = ['type' => $type];
                continue;
            }

            $href = is_array($mark['attrs'] ?? null) ? ($mark['attrs']['href'] ?? null) : null;

            // A link we will not follow is dropped, but the words stay. The
            // reader sees the sentence; they just do not get a link out of it.
            if (is_string($href) && self::linkIsSafe($href)) {
                $cleaned[] = ['type' => 'link', 'attrs' => ['href' => $href]];
            }
        }

        return $cleaned;
    }

    /**
     * Whether an address may become a link. "javascript:" and "data:" must
     * never get through; everything outside the three schemes below is
     * refused rather than guessed at.
     */
    private static function linkIsSafe(string $href): bool
    {
        return Str::startsWith(strtolower(trim($href)), self::SAFE_LINK_SCHEMES);
    }

    /**
     * The attributes one node type is allowed to carry.
     *
     * @param  mixed $attrs
     * @return array<string, mixed>
     */
    private static function cleanAttributes(string $type, $attrs): array
    {
        if (!is_array($attrs)) {
            return [];
        }

        $clean = [];

        if ($type === 'heading') {
            $level = $attrs['level'] ?? null;

            // A heading we do not recognise becomes the smallest one rather
            // than disappearing, so the writing is never lost.
            $clean['level'] = in_array($level, self::HEADING_LEVELS, true)
                ? $level
                : self::HEADING_LEVELS[0];
        }

        if ($type === 'paragraph' || $type === 'heading') {
            $align = $attrs['textAlign'] ?? null;

            // Left is the default, so it is not worth storing.
            if (is_string($align) && $align !== 'left' && in_array($align, self::ALIGNMENTS, true)) {
                $clean['textAlign'] = $align;
            }
        }

        if ($type === 'orderedList') {
            $start = $attrs['start'] ?? null;

            if (is_int($start) && $start > 1) {
                $clean['start'] = $start;
            }
        }

        return $clean;
    }

    /**
     * One node with an image address added, and the same done to everything
     * inside it.
     *
     * @param  mixed $node
     * @return mixed
     */
    private static function addUrlToNode($node)
    {
        if (!is_array($node)) {
            return $node;
        }

        if (($node['type'] ?? null) === 'image' && isset($node['attrs']['path'])) {
            $node['attrs']['src'] = self::imageUrl($node['attrs']['path']);
        }

        if (isset($node['content']) && is_array($node['content'])) {
            $node['content'] = array_map([self::class, 'addUrlToNode'], $node['content']);
        }

        return $node;
    }

    /**
     * Walks the tree and collects every piece of text into $words.
     *
     * @param mixed             $node
     * @param array<int,string> $words
     */
    private static function collectText($node, array &$words): void
    {
        if (!is_array($node)) {
            return;
        }

        if (isset($node['text']) && is_string($node['text'])) {
            $words[] = $node['text'];
        }

        if (isset($node['content']) && is_array($node['content'])) {
            foreach ($node['content'] as $child) {
                self::collectText($child, $words);
            }
        }
    }
}
