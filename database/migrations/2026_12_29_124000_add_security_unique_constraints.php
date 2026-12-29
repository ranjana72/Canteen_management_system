<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('payments', ['transaction_id'], 'unique')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unique('transaction_id');
            });
        }

        if (! Schema::hasIndex('feedbacks', 'feedbacks_order_user_unique', 'unique')) {
            Schema::table('feedbacks', function (Blueprint $table) {
                $table->unique(['order_id', 'user_id'], 'feedbacks_order_user_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('payments', ['transaction_id'], 'unique')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropUnique(['transaction_id']);
            });
        }

        if (Schema::hasIndex('feedbacks', 'feedbacks_order_user_unique', 'unique')) {
            Schema::table('feedbacks', function (Blueprint $table) {
                $table->dropUnique('feedbacks_order_user_unique');
            });
        }
    }
};
