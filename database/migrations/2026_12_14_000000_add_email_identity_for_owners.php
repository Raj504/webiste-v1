<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gym owners now sign up and log in with an email address instead of a phone
 * number, because we do not have an SMS provider yet. Email OTPs go out over
 * the SMTP we already use for invoices.
 *
 * Travelers are NOT affected — they keep phone + OTP.
 *
 * Three changes:
 *   1. users.phone becomes nullable, so an owner can leave it blank.
 *      MySQL allows many NULLs inside a unique index, so travelers keep
 *      their "one account per phone number" guarantee.
 *   2. users.email moves from a global unique index to a unique index on
 *      (email, role). The same person may have a traveler account and an
 *      owner account — RegisterService already scopes its duplicate check
 *      by role, so the index should match that.
 *   3. otp_codes gets a nullable email column, and its phone column becomes
 *      nullable. One row = one OTP, on whichever channel it was sent.
 *
 * Note on raw SQL: this project does not install doctrine/dbal, so Laravel 9
 * cannot run ->change() or renameColumn(). Changing a column type therefore
 * needs a plain ALTER TABLE. That statement is MySQL-specific, so it is
 * skipped on other drivers (a fresh SQLite test DB is built by the original
 * create-table migrations and does not need the change).
 */
class AddEmailIdentityForOwners extends Migration
{
    public function up()
    {
        $isMysql = Schema::getConnection()->getDriverName() === 'mysql';

        // 1. Let an owner register without a phone number.
        if ($isMysql) {
            DB::statement('ALTER TABLE users MODIFY phone VARCHAR(15) NULL');
        }

        // 2. Email is unique per role, not globally.
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_email_unique');
            $table->unique(['email', 'role'], 'users_email_role_unique');
        });

        // 3. An OTP row now belongs to either a phone or an email.
        Schema::table('otp_codes', function (Blueprint $table) {
            $table->string('email')->nullable()->after('phone')->index();
        });

        if ($isMysql) {
            DB::statement('ALTER TABLE otp_codes MODIFY phone VARCHAR(15) NULL');
        }
    }

    public function down()
    {
        $isMysql = Schema::getConnection()->getDriverName() === 'mysql';

        Schema::table('otp_codes', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->dropColumn('email');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_email_role_unique');
            $table->unique('email', 'users_email_unique');
        });

        // Rolling back only works if every row still has a phone number.
        if ($isMysql) {
            DB::statement('ALTER TABLE otp_codes MODIFY phone VARCHAR(15) NOT NULL');
            DB::statement('ALTER TABLE users MODIFY phone VARCHAR(15) NOT NULL');
        }
    }
}
