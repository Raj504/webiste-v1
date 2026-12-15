<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The prose on the About page, so it can be edited without a deploy.
 *
 * One row per titled section, in the order they are read. The designed
 * parts of that page - the hero, the booking steps, the partner terms and
 * the list of cities - stay in the frontend, because they are product facts
 * with layouts of their own rather than writing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('about_sections', function (Blueprint $table) {
            $table->id();
            $table->string('heading', 200);

            // The editor's document, as JSON. Never HTML - see RichDocument.
            $table->text('body');

            // Lowest first. Gaps are fine; only the order matters.
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            // The public endpoint reads the whole table in this order, every
            // time. It is a handful of rows, but the index means that read
            // never sorts anything in memory.
            $table->index('sort_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('about_sections');
    }
};
