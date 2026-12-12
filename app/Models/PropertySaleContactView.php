<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Property for sale: a signed-in customer saw this post's number (daily limit, and "seen once, shown again"). */
class PropertySaleContactView extends Model
{
    protected $fillable = ['property_sale_id', 'customer_id'];
}
