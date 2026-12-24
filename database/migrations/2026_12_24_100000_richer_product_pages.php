<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-12-24 (after comparing Amazon, Flipkart, Meesho): the product page gets highlights, a details table and
 * questions & answers, and buyers rate the product itself (a shop rating says nothing about one jar of honey).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('highlights')->nullable()->after('description'); // ["Raw, unheated", …]
            $table->json('details')->nullable()->after('highlights');     // [{"label": "Best before", "value": "24 months"}, …]
            $table->json('faqs')->nullable()->after('details');           // [{"q": "…", "a": "…"}, …]
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketplace_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 1000)->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['marketplace_order_id', 'product_id']); // one rating per item per order
            $table->index(['product_id', 'hidden_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reviews');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['highlights', 'details', 'faqs']));
    }
};
