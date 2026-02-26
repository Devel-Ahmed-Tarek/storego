<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DropshippingStoreProduct extends Model
{
    use SoftDeletes;
    
    protected $fillable = [
        'store_id',
        'product_id',
        'selling_price',
        'dropshipping_fee_id',
        'category_id',
        'is_active',
        'is_available',
        'is_featured',
        'is_trending',
    ];
    
    protected $casts = [
        'selling_price' => 'decimal:2',
        'is_active' => 'boolean',
        'is_available' => 'boolean',
        'is_featured' => 'boolean',
        'is_trending' => 'boolean',
    ];
    
    /**
     * Get the store that owns this dropshipping product.
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
    
    /**
     * Get the product.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
    
    /**
     * Get the dropshipping fee.
     */
    public function dropshippingFee(): BelongsTo
    {
        return $this->belongsTo(DropshippingFee::class);
    }
    
    /**
     * Get the category (from reseller's store).
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
    
    /**
     * Check if product is available (has quantity)
     */
    public function checkAvailability(): bool
    {
        if (!$this->product || !$this->product->is_dropshipping_enabled) {
            return false;
        }
        
        $availableQuantity = $this->product->dropshipping_available_quantity ?? 0;
        return $availableQuantity > 0;
    }
    
    /**
     * Update availability based on product quantity
     */
    public function updateAvailability(): void
    {
        $this->is_available = $this->checkAvailability();
        $this->save();
    }
}
