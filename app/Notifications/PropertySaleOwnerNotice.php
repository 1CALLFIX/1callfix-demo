<?php

namespace App\Notifications;

use App\Models\PropertySale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Property for sale: property_sale.* messages to the real owner (a new price to OK, shown to buyers, sold) and to the
 * person who posted (the owner's answer, the team's answer). Never carries the survey number or the owner's number.
 */
class PropertySaleOwnerNotice extends Notification
{
    use Queueable;

    /** Events the owner gets; all others go to the person who posted. */
    private const TO_OWNER = ['price_asked', 'owner_verified', 'sold'];

    public function __construct(private string $event, private PropertySale $sale, private array $channels)
    {
    }

    public function via($notifiable): array
    {
        return $this->channels;
    }

    public function eventKey(): string
    {
        return "property_sale.{$this->event}";
    }

    /** @return array{0: string, 1: string} title and message */
    private function copy(): array
    {
        $s = $this->sale;
        $agent = $s->user?->name ?? 'The agent';
        $price = PropertySale::money($s->price);

        return match ($this->event) {
            'price_asked' => ['Is this price OK?', "{$agent} wants to change the price of your property \"{$s->title}\" to ".PropertySale::money($s->pending_price).". Buyers see {$price} until you say OK."],
            'owner_verified' => ['Your property is now shown to buyers', "\"{$s->title}\" is up at {$price}, posted by {$agent}. You can stop it any time."],
            'sold' => ['Your property is marked as sold', "{$agent} marked \"{$s->title}\" as sold. The price shown to buyers was {$price}. If this is wrong, please contact us."],
            'owner_said_yes' => ['The owner said yes', "The owner agreed that you sell \"{$s->title}\" at {$price}."],
            'owner_said_no' => ['The owner said no', "The owner said they did not allow you to sell \"{$s->title}\". The post is closed."],
            'owner_withdrew' => ['The owner stopped this post', "The owner stopped \"{$s->title}\". It no longer shows to buyers. Please talk to the owner."],
            'price_agreed' => ['New price is live', "The owner agreed to {$price} for \"{$s->title}\"."],
            'price_refused' => ['The owner did not agree to the new price', "\"{$s->title}\" stays at {$price}."],
            'shown' => ['Your property is up', "Buyers can see \"{$s->title}\" now. Want the ✓ Verified badge? Add your papers and we check them."],
            'papers_unclear' => ['Please add a clearer paper', "\"{$s->title}\" is still up. For the Verified badge: {$s->rejection_reason}"],
            'verified' => ['Verified! Your property is up', "We checked the papers of \"{$s->title}\". Buyers see it with the ✓ Verified badge."],
            'needs_changes' => ['Please change your property post', "\"{$s->title}\": {$s->rejection_reason} Change it and send it again, free."],
            'refused' => ['We could not verify this property', "\"{$s->title}\": {$s->rejection_reason}"],
            'check_expired' => ['Your property needs a new check', "The papers check of \"{$s->title}\" is over a year old, so buyers no longer see it. Open it and send it for a new check."],
            default => ['Property for sale update', "\"{$s->title}\" was updated."],
        };
    }

    public function toMail($notifiable): MailMessage
    {
        [$subject, $body] = $this->copy();

        return (new MailMessage)->subject($subject)->line($body)->action('Open', $this->pushLink($notifiable));
    }

    public function toSms($notifiable): string
    {
        return $this->copy()[1];
    }

    public function toPush($notifiable): array
    {
        [$title, $body] = $this->copy();

        return ['title' => $title, 'body' => $body];
    }

    public function pushLink($notifiable): string
    {
        return in_array($this->event, self::TO_OWNER, true) ? route('customer.properties-for-me') : route('customer.property-sales');
    }
}
