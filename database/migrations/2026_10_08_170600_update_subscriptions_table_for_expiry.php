<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('subscriptions', 'expired_at')) {
                $table->timestamp('expired_at')->nullable()->after('expires_at');
            }
        });

        // Drop duplicate column if it exists.
        if (Schema::hasColumn('subscriptions', 'service_plan_id')) {
            Schema::table('subscriptions', function (Blueprint $table) {
                // Guard: only drop if plan_id column exists.
                if (Schema::hasColumn('subscriptions', 'plan_id')) {
                    $table->dropColumn('service_plan_id');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('subscriptions', 'expired_at')) {
                $table->dropColumn('expired_at');
            }
        });
    }
};