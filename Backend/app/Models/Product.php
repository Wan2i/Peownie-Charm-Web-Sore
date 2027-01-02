<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $primaryKey = 'product_id';

    protected $fillable = [
        'category_id',
        'name',
        'image',
        'description',
        'base_price',
        'is_active'
    ];

    protected $casts = [
        'is_active' => 'boolean'
    ];

    public function category()
    {
        return $this->belongsTo(
            Category::class,
            'category_id',
            'category_id'
        );
    }

    public function variants()
    {
        return $this->hasMany(
            ProductVariant::class,
            'product_id',
            'product_id'
        );
    }

    // Laravel Eloquent accessor for image_url
    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image) {
            return null;
        }

        return Str::startsWith(
            $this->image,
            ['http://', 'https://']
        )
            ? $this->image
            : asset('storage/' . $this->image);
    }
}
