<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the three admin lists.
 *
 * Every admin page asks the same shape of question: "rows with this status,
 * newest first, 50 at a time". None of these three tables could answer that
 * without a full scan:
 *
 *   gyms        — status and created_at both unindexed. /admin/gyms filters by
 *                 status and sorts by created_at.
 *   bookings    — the Razorpay ids are indexed and the foreign keys get their
 *                 own indexes, but status and created_at have neither.
 *                 /admin/bookings filters by status and sorts by created_at.
 *   settlements — payout_status and created_at unindexed. The settlements page
 *                 has always run a COUNT and a SUM over
 *                 payout_status = 'pending' on every single load, so this one
 *                 was overdue before the admin panel existed.
 *
 * Column order matters: status first, created_at second. MySQL can use a
 * composite index for "WHERE status = ? ORDER BY created_at" only when the
 * equality column comes first. The other way round it would sort fine and
 * filter badly.
 *
 * This migration touches indexes only. It does not read, write, update or
 * delete a single row.
 *
 * Note on running it: adding an index locks the table briefly while MySQL
 * builds it. On a small table that is milliseconds. On a large one, run it in
 * a quiet window.
 */
class AddIndexesForAdminLists extends Migration
{
    public function up()
    {
        Schema::table('gyms', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'gyms_status_created_at_index');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'bookings_status_created_at_index');
        });

        Schema::table('settlements', function (Blueprint $table) {
            $table->index(['payout_status', 'created_at'], 'settlements_payout_status_created_at_index');
        });
    }

    public function down()
    {
        Schema::table('gyms', function (Blueprint $table) {
            $table->dropIndex('gyms_status_created_at_index');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_status_created_at_index');
        });

        Schema::table('settlements', function (Blueprint $table) {
            $table->dropIndex('settlements_payout_status_created_at_index');
        });
    }
}
