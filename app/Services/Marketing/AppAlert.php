<?php

namespace App\Services\Marketing;

use App\Models\City;
use App\Models\NotificationCampaign;
use App\Models\SocialPost;
use App\Services\CampaignService;
use Illuminate\Support\Str;

/**
 * A social post as a phone alert in our own apps (owner 2026-12-29: "same will be send thru notification inside the
 * customer app, vendor app, rider app"). Goes through the Notification Center like any campaign, so it is listed and logged
 * there. One alert per person, even with two of our apps: the Customer app first, else the app they have. Only the post's
 * own city (everyone, while there is one live city: a new customer has no saved address yet).
 */
class AppAlert
{
    public function __construct(private CampaignService $campaigns) {}

    public function send(SocialPost $post): NotificationCampaign
    {
        $city = $post->city_id && City::where('is_active', true)->count() > 1;
        $franchise = $city && $post->franchise_id;

        return $this->campaigns->send(NotificationCampaign::create([
            'category' => 'business', 'type' => 'promotion', 'title' => Str::limit($post->title, 60),
            'message' => Str::limit(trim(preg_replace('/\s+/u', ' ', (string) ($post->caption_en ?: $post->caption_te))), 150),
            'action_url' => ($link = $post->trackedLink('app')) && strlen($link) <= 255 ? $link : null,
            'recipient_type' => 'everyone', 'scope_type' => $franchise ? 'franchise' : ($city ? 'city' : 'global'),
            'scope_id' => $franchise ? $post->franchise_id : ($city ? $post->city_id : null),
            'filters' => ['active_only' => true, 'app_only' => true], 'channels' => 'push', 'status' => 'draft', 'created_by' => $post->created_by,
        ]));
    }
}
