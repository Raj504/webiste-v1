<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reviews work like Google reviews now: any logged-in user can review any gym,
 * once per gym, whether or not they ever booked it.
 *
 * Three things happen here, in this order, and the order matters:
 *
 *  1. Delete duplicate reviews, keeping only the newest review per
 *     (gym_id, user_id) pair. Without this step, step 3 fails with a
 *     duplicate-key error on any database that already holds duplicates.
 *  2. Retire the old UNIQUE index on booking_id. A review no longer needs a
 *     booking, so most rows will hold NULL there, and one user may review the
 *     same gym after several bookings.
 *  3. Add the UNIQUE index on (gym_id, user_id) — the "one review per user per
 *     gym" rule, enforced by the database and not only by the controller.
 *
 * THIS MIGRATION DELETES ROWS. See the comment on dropDuplicateReviews() for
 * exactly which ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->dropDuplicateReviews();

        // Add a plain index on booking_id BEFORE dropping the unique one.
        // MySQL refuses to drop an index that a foreign key depends on, and
        // booking_id has a foreign key to bookings. Leaving a plain index
        // behind keeps that foreign key satisfied, so the constraint itself
        // never has to be dropped and recreated.
        Schema::table('reviews', function (Blueprint $table) {
            $table->index('booking_id');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['booking_id']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->unique(['gym_id', 'user_id']);
        });
    }

    public function down(): void
    {
        // Note: this does NOT bring back the reviews that up() deleted. Those
        // are gone for good. Everything else is put back as it was.
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['gym_id', 'user_id']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->unique('booking_id');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex(['booking_id']);
        });
    }

    /**
     * Keep one review per (gym_id, user_id) pair and delete the rest.
     *
     * The review kept is the newest by created_at; if two share the same
     * created_at, the one with the higher id wins. Every other review by that
     * user for that gym is deleted outright — its rating, its comment, and any
     * owner reply sitting on it.
     *
     * Pairs with only one review are never touched, so on a database where
     * every user already has at most one review per gym this deletes nothing.
     */
    private function dropDuplicateReviews(): void
    {
        $duplicatePairs = DB::table('reviews')
            ->select('gym_id', 'user_id')
            ->groupBy('gym_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicatePairs as $pair) {
            $keepId = DB::table('reviews')
                ->where('gym_id', $pair->gym_id)
                ->where('user_id', $pair->user_id)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->value('id');

            $deletedCount = DB::table('reviews')
                ->where('gym_id', $pair->gym_id)
                ->where('user_id', $pair->user_id)
                ->where('id', '!=', $keepId)
                ->delete();

            // Printed so whoever runs the migration keeps a record of it.
            echo "reviews: gym {$pair->gym_id}, user {$pair->user_id} — kept review {$keepId}, deleted {$deletedCount}." . PHP_EOL;
        }
    }
};
