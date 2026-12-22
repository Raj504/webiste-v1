<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a "Log in as owner" visit be opened with changes allowed.
 *
 * true  = view only (what every visit was before this column existed)
 * false = the team member ticked "Allow changes" on the button
 *
 * Default true, so every existing row and any row made without a choice stays
 * view only. The safe answer is the one that happens when nobody picks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_impersonations', function (Blueprint $table) {
            $table->boolean('read_only')->default(true)->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('admin_impersonations', function (Blueprint $table) {
            $table->dropColumn('read_only');
        });
    }
};
