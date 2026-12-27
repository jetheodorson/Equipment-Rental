<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create temporary replay protection storage for authenticated
     * Laravel-to-Express bridge requests.
     *
     * The primary key enforces atomic nonce uniqueness across
     * concurrent requests and Express application instances.
     */
    public function up(): void
    {
        Schema::create('auth_bridge_nonces', function (Blueprint $table) {
            $table->engine = 'InnoDB';

            // Store the validated 128-bit hexadecimal request nonce.
            $table->char('nonce', 32)
                ->charset('ascii')
                ->collation('ascii_bin')
                ->primary();

            // Store expiration as a Unix timestamp in seconds.
            $table->unsignedBigInteger('expires_at');

            // Support efficient removal of expired nonce records.
            $table->index(
                'expires_at',
                'auth_bridge_nonces_expires_at_index'
            );
        });
    }

    /**
     * Remove transitional replay protection storage independently
     * of the protected application baseline.
     *
     * Disable bridge traffic before rolling back this migration.
     */
    public function down(): void
    {
        Schema::dropIfExists('auth_bridge_nonces');
    }
};
