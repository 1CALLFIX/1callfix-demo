<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-12-05 ("Trusted shops skip"): a shop whose products an admin approved by hand, with none refused, adds new
 * products straight to its shop (App\Services\Catalog\ProductApproval). So each product records who approved it and
 * when, and when an admin refused or took it down. Nothing older is guessed: products approved before this have no
 * approver and do not count.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('is_approved')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->timestamp('refused_at')->nullable()->after('approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approved_at', 'refused_at']);
        });
    }
};
