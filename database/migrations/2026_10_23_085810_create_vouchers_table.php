<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('plan_id')->index();

            $table->string('code', 16)->unique();
            $table->decimal('price', 12, 2);

            $table->string('status', 16)->default('unused');   // unused | redeemed | expired
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->unsignedBigInteger('redeemed_by_customer_id')->nullable()->index();
            $table->string('redeemed_by_mac', 17)->nullable();

            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->string('batch_reference', 64)->nullable()->index();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vouchers');
    }
};
