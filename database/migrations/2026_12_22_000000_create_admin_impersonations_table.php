<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The log of every "Log in as owner" from the admin panel.
 *
 * One row per time somebody on the team opened a gym owner's account. The row
 * is made when they click the button and is then filled in as the session
 * goes on, so it answers: who, which gym, why, when, from where, and how it
 * ended.
 *
 * No foreign keys on purpose. This is an audit trail, and it has to outlive
 * the things it points at: a deleted token, a removed gym or a deleted owner
 * must not take the record of the visit with it. The names are also copied
 * into the row for the same reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_impersonations', function (Blueprint $table) {
            $table->id();

            // Who did it. The admin panel has one shared password, so this is
            // the name the team member typed in. It says who they claim to be,
            // it does not prove it - the IP and browser below are the backup.
            $table->string('admin_name', 100);

            // Why they opened the account. Required, so every visit has a
            // ticket number or a sentence next to it.
            $table->string('reason', 500);

            // Whose account.
            $table->unsignedBigInteger('gym_id');
            $table->unsignedBigInteger('owner_id');
            $table->string('gym_name', 200);
            $table->string('owner_name', 200);

            // The one-time code that goes in the link to the website. Only the
            // hash is kept, so a database dump cannot be used to open an
            // account. Unique, because the exchange looks the row up by it.
            $table->char('code_hash', 64)->unique();
            $table->dateTime('code_expires_at');

            // Filled in when the website swaps the code for a token.
            // started_at stays null if the link was never opened.
            $table->dateTime('started_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->unsignedBigInteger('token_id')->nullable();

            // Filled in when the session stops being usable, and how.
            // 'signed_out' is the Exit button, 'expired' is the time limit.
            $table->dateTime('ended_at')->nullable();
            $table->string('ended_how', 20)->nullable();

            // From the admin panel request that made the row.
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamps();

            // The access log page: newest first, optionally for one gym.
            $table->index('created_at');
            $table->index(['gym_id', 'created_at']);

            // Looked up on every API request made with an impersonation token.
            $table->index('token_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_impersonations');
    }
};
