<?php

namespace App\Http\Resources;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    

    public function toArray(Request $request): array
    {
        $img = $this->image ? asset('storage/' . $this->image) : null;

        return [
            'product_id' => $this->product_id,
            'name' => $this->name,
            'slug' => (string)$this->slug, //fe uses slug for lookup
            'description' => $this->description,
            'price_cents' => (int) round($this->base_price*100), //convert to cents for fe
            'stock' => (int)($this->stock ?? 0), 
            'is_active' => $this->is_active,
            'image_url' => $img
            ? (Str::startsWith($img, ['http://', 'https://']) ? $img : asset('storage/' . $img))
            : null,
            'category'    => $this->whenLoaded('category', fn () => [
                'category_id' => $this->category->category_id,
                'name' => $this->category->name,
                'slug' => Str::slug($this->category->name),
            ]),
            'variants'    => $this->whenLoaded('variants', fn () => $this->variants->map(fn ($v) => [
                'variant_id'  => $v->productvariant_id,
                'colour'      => $v->colour,
                'price_cents' => (int) round($v->price * 100),
                'stock'       => $v->stock_qty,
            ])),
        ];
    }
}
