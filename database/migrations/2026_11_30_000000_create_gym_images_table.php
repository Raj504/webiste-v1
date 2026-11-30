<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();

            // Path on the "public" disk, e.g. "gym-images/abc123.jpg".
            // We store the path, not a full URL, so moving the app to a new
            // domain (or to S3 later) does not break every saved row.
            $table->string('path');

            // Lower number shows first. Photo 0 is the cover photo used on
            // search cards and at the top of the gym page.
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();

            // Every read is "give me this gym's photos in order", so index
            // both columns together instead of scanning the table.
            $table->index(['gym_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_images');
    }
};
