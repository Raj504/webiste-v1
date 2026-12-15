<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();

            // What the post's URL is: /blog/<slug> on the website. Unique,
            // because two posts sharing a slug would make one unreachable.
            $table->string('slug', 180)->unique();

            $table->string('title', 200);

            // The one or two sentences under the title, on the index and at
            // the top of the post. Also what search engines and link previews
            // show, so it is required rather than nullable.
            $table->string('standfirst', 300);

            // One of a short list the admin form offers ("City guide",
            // "Training", "Gym owners", "Pricing"). Kept as a plain string
            // rather than an enum so adding a topic needs no ALTER TABLE on a
            // table that will only ever hold a few hundred rows.
            $table->string('topic', 40);

            // The article itself, in the simple format the admin form explains:
            // a blank line between paragraphs, a line starting with "## " for a
            // heading, a line starting with "- " for a list item. It is stored
            // exactly as it was typed and turned into blocks when it is read,
            // so no HTML is ever kept here and none can be injected.
            $table->text('body');

            // Worked out from the body whenever a post is saved, never typed
            // in. Stored instead of recalculated on every read so the public
            // list does not have to load every article's full text.
            $table->unsignedTinyInteger('reading_minutes')->default(1);

            // Null means a draft: written but not visible on the website. A
            // date means it is published, and the date is what the post shows.
            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            // The public list is always "published posts, newest first". This
            // index covers both halves of that query.
            $table->index('published_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
    }
};
