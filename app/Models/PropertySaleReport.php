<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Property for sale: one person's report on a post (one per person per post). The team dismisses or upholds it. */
class PropertySaleReport extends Model
{
    /** Tap-to-pick reasons a customer can give. */
    public const REASONS = [
        'not_owner' => 'Not the real owner',
        'already_sold' => 'Already sold',
        'agent_as_owner' => 'Agent posing as owner',
        'wrong_details' => 'Wrong price or details',
        'other' => 'Something else',
    ];

    protected $fillable = ['property_sale_id', 'user_id', 'reason', 'note', 'status', 'handled_by', 'handled_at'];

    protected $casts = ['handled_at' => 'datetime'];

    public function sale() { return $this->belongsTo(PropertySale::class, 'property_sale_id'); }
    public function user() { return $this->belongsTo(User::class); }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
