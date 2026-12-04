<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE customers
            MODIFY status ENUM('lead', 'active', 'suspended', 'inactive', 'terminated')
            NOT NULL DEFAULT 'active'
        ");
    }

    public function down(): void
    {
        DB::statement("
            ALTER TABLE customers
            MODIFY status ENUM('active', 'suspended', 'inactive', 'terminated')
            NOT NULL DEFAULT 'active'
        ");
    }
};