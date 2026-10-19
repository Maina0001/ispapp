<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            // Add last_billed_at if it's missing (needed as an anchor position)
            if (! Schema::hasColumn('subscriptions', 'last_billed_at')) {
                $table->timestamp('last_billed_at')->nullable();
            }
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            foreach ([7, 3, 1] as $days) {
                $col = "reminder_{$days}d_sent_at";
                if (! Schema::hasColumn('subscriptions', $col)) {
                    $table->timestamp($col)->nullable()->after('last_billed_at');
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            foreach ([7, 3, 1] as $days) {
                $col = "reminder_{$days}d_sent_at";
                if (Schema::hasColumn('subscriptions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};