<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();

            // Which gym is being reviewed.
            $table->foreignId('gym_id')
                ->constrained()
                ->cascadeOnDelete();

            // Who wrote it.
            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();

            // The paid booking that earned the right to review. Nullable so a
            // review survives if the booking row is ever removed by hand, and
            // so we can seed reviews that came in before bookings existed.
            $table->foreignId('booking_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            // 1 to 5 stars. unsignedTinyInteger is one byte — plenty.
            $table->unsignedTinyInteger('rating');

            $table->text('comment')->nullable();

            // The gym owner's public reply, and when they posted it.
            $table->text('owner_reply')->nullable();
            $table->timestamp('replied_at')->nullable();

            $table->timestamps();

            // One booking can produce at most one review. MySQL lets several
            // rows hold NULL here, so reviews without a booking are fine.
            $table->unique('booking_id');

            // The owner dashboard always asks "this gym's reviews, newest
            // first", so index both columns together instead of scanning.
            $table->index(['gym_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
