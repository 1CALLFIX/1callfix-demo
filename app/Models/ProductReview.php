<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A buyer's rating of one product from a completed order (owner 2026-12-24). An admin can hide one, never edit it. */
class ProductReview extends Model
{
    protected $fillable = ['product_id', 'marketplace_order_id', 'customer_id', 'rating', 'comment', 'hidden_at', 'hidden_by'];

    protected $casts = ['rating' => 'integer', 'hidden_at' => 'datetime'];

    public function product() { return $this->belongsTo(Product::class); }
    public function order() { return $this->belongsTo(MarketplaceOrder::class, 'marketplace_order_id'); }
    public function customer() { return $this->belongsTo(User::class, 'customer_id'); }

    public function scopeVisible($query) { return $query->whereNull('hidden_at'); }

    /** Shown in public: the first name only, and no name once the account is deleted (AccountDeletionService). */
    public function buyerName(): string
    {
        if ($this->customer?->name === 'Deleted user') {
            return 'Customer';
        }

        return \Illuminate\Support\Str::before(trim((string) $this->customer?->name), ' ') ?: 'Customer';
    }
}
