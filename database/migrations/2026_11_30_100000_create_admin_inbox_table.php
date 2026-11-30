<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin → Messages & Alerts → Inbox (owner 2026-11-30: "every notification should be shown there"). One row per
 * admin per event (a new partner or franchise lead, a call request, documents to check, a KYC support request, a job
 * application, a critical system alert), written when the event happens to every admin allowed to act on it.
 * Kept apart from Laravel's `notifications` table on purpose: that one is the customer/partner app's in-app list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_inbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 40);
            $table->string('title', 191);
            $table->text('body')->nullable();
            // The admin page to open (route name for the menu badge, relative url with any query).
            $table->string('route', 120);
            $table->string('url', 500);
            $table->string('city', 120)->nullable();
            $table->nullableMorphs('subject');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
            $table->index(['user_id', 'route']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_inbox');
    }
};
