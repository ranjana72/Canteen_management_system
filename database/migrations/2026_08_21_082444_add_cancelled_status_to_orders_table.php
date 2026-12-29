<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('pending','confirmed','ready','delivered','cancelled') NOT NULL DEFAULT 'pending'");
            return;
        }

        // Portable fallback (e.g. SQLite used by the test suite)
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', ['pending', 'confirmed', 'ready', 'delivered', 'cancelled'])
                ->default('pending')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Any 'cancelled' rows must be reverted to 'pending' before shrinking the enum,
        // otherwise MySQL will reject the ALTER (or silently null/blank the column).
        DB::table('orders')->where('status', 'cancelled')->update(['status' => 'pending']);

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM('pending','confirmed','ready','delivered') NOT NULL DEFAULT 'pending'");
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', ['pending', 'confirmed', 'ready', 'delivered'])
                ->default('pending')->change();
        });
    }
};