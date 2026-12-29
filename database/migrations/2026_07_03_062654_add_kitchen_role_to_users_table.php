<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add 'kitchen' to the role enum in users table.
     * Run: php artisan migrate
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            // MySQL requires redefining the full enum to add a new value
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'student', 'kitchen') NOT NULL");
            return;
        }

        // Portable fallback (e.g. SQLite used by the test suite)
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'student', 'kitchen'])->change();
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'student') NOT NULL");
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'student'])->change();
        });
    }
};