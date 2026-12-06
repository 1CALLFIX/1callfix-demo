<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-12-06 ("Instantly if checks pass"): a new seller product that passes the automatic checks shows at once.
 * auto_approved_at: when the checks approved it (no person). wait_reason: why it still waits for a person, in plain
 * words the seller and the admin both see ("no photo yet" …).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('auto_approved_at')->nullable()->after('is_approved');
            $table->string('wait_reason', 255)->nullable()->after('auto_approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['auto_approved_at', 'wait_reason']);
        });
    }
};
