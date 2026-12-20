<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only migration used to verify reversible Laravel
 * schema changes following baseline establishment.
 */
return new class extends Migration
{
    /**
     * Add a temporary column to the equipment table.
     */
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->string('rollback_test_column', 100)
                ->nullable();
        });
    }

    /**
     * Reverse only the schema change owned by this migration.
     */
    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->dropColumn('rollback_test_column');
        });
    }
};