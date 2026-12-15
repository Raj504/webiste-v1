<?php

namespace App\Models;

use App\Services\Content\RichDocument;
use Illuminate\Database\Eloquent\Model;

/**
 * One titled section of the About page.
 *
 * There is no draft state here, unlike a blog post. The About page is a
 * single page somebody edits now and then, and a half-written section is
 * better deleted than hidden: a draft nobody can see is a thing to forget
 * about. Saving a section changes the website on its next refresh.
 */
class AboutSection extends Model
{
    protected $fillable = [
        'heading',
        'body',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    /**
     * Every section, in reading order.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function inOrder()
    {
        return self::orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * The body as a document the website can render, image addresses filled
     * in. Only their paths are stored.
     *
     * @return array<string, mixed>
     */
    public function bodyDocument(): array
    {
        return RichDocument::withImageUrls($this->bodyStored());
    }

    /**
     * The document exactly as it is stored.
     *
     * @return array<string, mixed>
     */
    public function bodyStored(): array
    {
        $decoded = json_decode($this->body ?? '', true);

        // A row somebody edited by hand must not take the page down.
        return is_array($decoded) ? $decoded : RichDocument::emptyDocument();
    }

    /**
     * The number a new section gets so it lands at the bottom.
     */
    public static function nextSortOrder(): int
    {
        return (int) self::max('sort_order') + 1;
    }
}
