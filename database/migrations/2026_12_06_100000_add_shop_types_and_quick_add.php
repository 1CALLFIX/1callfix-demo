<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-12-06: "the easiest local-commerce platform for a small Indian shop owner". Each kind of shop gets its own
 * short product form (App\Support\ShopTypes), and adding is measured against the targets (5 minutes for a product,
 * 15 for ten, 90% without help):
 *  - stores.shop_type: grocery, clothing, electronics, beauty, furniture, general or pharmacy (null = not chosen yet);
 *  - stores.drug_licence: a pharmacy's drug licence number (pharmacy shops stay closed until Shop Settings opens them);
 *  - stores.first_add_help / first_add_help_at: the one-tap answer "Did anyone help you add this?" (self | helped);
 *  - products.brand / model / warranty: the electronics form; products.needs_prescription: the pharmacy form;
 *  - products.add_seconds / added_via: how long adding it took and which way (form, copy, voice, list, photo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('shop_type', 20)->nullable()->after('module')->index();
            $table->string('drug_licence', 60)->nullable()->after('fssai_number');
            $table->string('first_add_help', 8)->nullable();
            $table->timestamp('first_add_help_at')->nullable();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->string('brand', 80)->nullable()->after('name');
            $table->string('model', 80)->nullable()->after('brand');
            $table->string('warranty', 40)->nullable()->after('model');
            $table->boolean('needs_prescription')->default(false)->after('warranty');
            $table->unsignedInteger('add_seconds')->nullable();
            $table->string('added_via', 12)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['brand', 'model', 'warranty', 'needs_prescription', 'add_seconds', 'added_via']);
        });
        Schema::table('stores', function (Blueprint $table) {
            $table->dropIndex(['shop_type']);
            $table->dropColumn(['shop_type', 'drug_licence', 'first_add_help', 'first_add_help_at']);
        });
    }
};
