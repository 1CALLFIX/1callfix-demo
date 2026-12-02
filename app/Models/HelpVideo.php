<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How-to video (owner 2026-12-02): a YouTube link for customers, partners or riders. See App\Support\HelpVideos. */
class HelpVideo extends Model
{
    protected $fillable = ['audience', 'topic', 'title', 'youtube_id', 'language', 'sort_order', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    /** YouTube's small picture: about 10 KB, the only thing a page loads until someone taps play. */
    public function thumbnailUrl(): string
    {
        return 'https://i.ytimg.com/vi/'.$this->youtube_id.'/mqdefault.jpg';
    }

    /** The privacy-friendly YouTube player (no cookies until play), loaded only on tap. */
    public function embedUrl(): string
    {
        return 'https://www.youtube-nocookie.com/embed/'.$this->youtube_id.'?autoplay=1&rel=0&playsinline=1&modestbranding=1';
    }

    public function watchUrl(): string
    {
        return 'https://www.youtube.com/watch?v='.$this->youtube_id;
    }
}
