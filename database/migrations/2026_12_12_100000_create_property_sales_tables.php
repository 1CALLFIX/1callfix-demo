<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Property for sale (owner 2026-12-12): land, plots, houses and flats posted by their owners or by a badged agent the
 * owner said yes to. The team checks the ownership papers (a paid check, listing_fees type "property_sale") before
 * customers see a post. Contact only: no sale money runs through us. Papers live on the private disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('franchise_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('posted_by', 10)->default('owner'); // owner | agent
            $table->string('kind', 20);
            $table->string('title', 160);
            $table->string('slug', 180)->unique();
            $table->decimal('area_value', 12, 2)->nullable();
            $table->string('area_unit', 12)->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->decimal('pending_price', 14, 2)->nullable(); // an agent's new price, waiting for the owner's OK
            $table->boolean('negotiable')->default(false);
            $table->unsignedTinyInteger('bedrooms')->nullable();
            $table->unsignedInteger('built_up_sqft')->nullable();
            $table->string('facing', 10)->nullable();
            $table->boolean('road_facing')->default(false);
            $table->string('layout_approval', 12)->nullable();
            $table->text('about')->nullable();
            $table->string('landmark', 160)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('cover_image')->nullable();
            $table->json('photos')->nullable();
            // Private: the checking team only, never a public page.
            $table->string('survey_number', 80)->nullable();
            $table->string('owner_name', 120)->nullable();
            $table->string('owner_phone', 20)->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('owner_confirm_token', 64)->nullable()->unique();
            $table->timestamp('owner_confirmed_at')->nullable();
            $table->string('owner_confirmed_via', 8)->nullable(); // link | call
            $table->timestamp('owner_withdrew_at')->nullable();
            $table->string('status', 20)->default('draft'); // draft | in_review | approved | rejected | refused
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('check_expires_at')->nullable();
            $table->boolean('check_name_ok')->default(false);
            $table->boolean('check_record_ok')->default(false);
            $table->boolean('check_ec_ok')->default(false);
            $table->text('check_note')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->timestamp('featured_until')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->unsignedSmallInteger('open_reports')->default(0);
            $table->timestamp('hidden_for_reports_at')->nullable();
            $table->timestamps();
            $table->index(['franchise_id', 'status', 'is_active']);
            $table->index(['user_id', 'status']);
            $table->index('owner_phone');
        });

        Schema::create('property_sale_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_sale_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->timestamps();
        });

        Schema::create('property_sale_contact_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['property_sale_id', 'customer_id'], 'prop_sale_views_unique');
        });

        Schema::create('property_sale_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 60);
            $table->string('note', 500)->nullable();
            $table->string('status', 12)->default('open'); // open | dismissed | upheld
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->unique(['property_sale_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_sale_reports');
        Schema::dropIfExists('property_sale_contact_views');
        Schema::dropIfExists('property_sale_documents');
        Schema::dropIfExists('property_sales');
    }
};
