<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * amenities.icon was created with an emoji as its default, so every insert
     * that left the icon out stored that emoji. Nothing displays the icon any
     * more, so the default becomes an empty string.
     *
     * Rows that already hold an emoji are left exactly as they are. This only
     * changes what a future insert gets when it sends no icon.
     *
     * Raw SQL, because changing an existing column with the schema builder needs
     * doctrine/dbal and this project does not install it.
     */
    public function up(): void
    {
        if (DB::getDriverName() != 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE `amenities` ALTER COLUMN `icon` SET DEFAULT ''");
    }

    public function down(): void
    {
        if (DB::getDriverName() != 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE `amenities` ALTER COLUMN `icon` SET DEFAULT '🏋️'");
    }
};
