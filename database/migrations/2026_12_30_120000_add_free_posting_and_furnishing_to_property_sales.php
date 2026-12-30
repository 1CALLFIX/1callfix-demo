<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Owner 2026-12-30: furnishing and extras on the property form; free posts without the Verified badge. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_sales', function (Blueprint $table) {
            $table->string('furnishing', 12)->nullable();
            $table->json('features')->nullable();
            $table->timestamp('free_ok_at')->nullable();          // the team let it up without a papers check
            $table->timestamp('check_requested_at')->nullable();  // waiting for the papers check (the Verified badge)
        });
    }

    public function down(): void
    {
        Schema::table('property_sales', function (Blueprint $table) {
            $table->dropColumn(['furnishing', 'features', 'free_ok_at', 'check_requested_at']);
        });
    }
};
