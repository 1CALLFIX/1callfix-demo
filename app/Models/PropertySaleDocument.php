<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Property for sale: one photo / PDF of an ownership paper, on the private disk. Only the checking team opens it. */
class PropertySaleDocument extends Model
{
    protected $fillable = ['property_sale_id', 'kind', 'path', 'original_name'];

    protected $hidden = ['path'];

    public function sale() { return $this->belongsTo(PropertySale::class, 'property_sale_id'); }

    public function kindLabel(): string
    {
        return PropertySale::DOC_KINDS[$this->kind] ?? $this->kind;
    }
}
