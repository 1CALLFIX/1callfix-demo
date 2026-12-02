<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How-to videos (owner 2026-12-02): short YouTube videos for customers, partners and riders, one topic each ("Book a
 * service", "Join as a partner", "Get paid" ...). Only the YouTube link is kept; the video plays from YouTube when
 * someone taps it, so the app stays light. Admin → Website & Pages → How-to videos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_videos', function (Blueprint $table) {
            $table->id();
            $table->string('audience', 20);          // customer | partner | rider
            $table->string('topic', 40);             // App\Support\HelpVideos::TOPICS key
            $table->string('title', 150);
            $table->string('youtube_id', 20);
            $table->string('language', 10)->default('en');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['audience', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_videos');
    }
};
