<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DropshippingOrder extends Model
{
    protected $fillable = [
        'order_id',
        'supplier_product_id',
        'supplier_store_id',
        'reseller_store_id',
        'supplier_price',
        'supplier_currency',
        'reseller_price',
        'reseller_currency',
        'supplier_price_usd',
        'reseller_price_usd',
        'profit_amount_usd',
        'commission_amount_usd',
        'profit_coins',
        'commission_coins',
        'exchange_rate_supplier',
        'exchange_rate_reseller',
        'exchange_rate_timestamp',
        'status',
        'confirmed_at',
        'shipped_at',
        'delivered_at',
        'rejected_at',
        'rejection_reason',
        'tracking_number',
        'shipping_managed_at',
        // SideUp Integration Fields
        'sideup_order_id',
        'sideup_shipment_code',
        'sideup_tracking_code',
        'sideup_status',
        'sideup_courier',
        'is_international_shipping',
        'sideup_synced_at',
    ];
    
    protected $casts = [
        'supplier_price' => 'decimal:2',
        'reseller_price' => 'decimal:2',
        'supplier_price_usd' => 'decimal:2',
        'reseller_price_usd' => 'decimal:2',
        'profit_amount_usd' => 'decimal:2',
        'commission_amount_usd' => 'decimal:2',
        'profit_coins' => 'integer',
        'commission_coins' => 'integer',
        'exchange_rate_supplier' => 'decimal:6',
        'exchange_rate_reseller' => 'decimal:6',
        'exchange_rate_timestamp' => 'datetime',
        'confirmed_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'rejected_at' => 'datetime',
        'shipping_managed_at' => 'datetime',
        // SideUp fields
        'sideup_order_id' => 'integer',
        'is_international_shipping' => 'boolean',
        'sideup_synced_at' => 'datetime',
    ];
    
    /**
     * Get the order.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
    
    /**
     * Get the supplier product.
     */
    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'supplier_product_id');
    }
    
    /**
     * Get the supplier store.
     */
    public function supplierStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'supplier_store_id');
    }
    
    /**
     * Get the reseller store.
     */
    public function resellerStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'reseller_store_id');
    }
    
    /**
     * Get pending coins for this order.
     */
    public function pendingCoins(): HasMany
    {
        return $this->hasMany(DropshippingPendingCoin::class);
    }
    
    /**
     * Get total pending coins.
     */
    public function getTotalPendingCoins(): int
    {
        return $this->pendingCoins()
            ->whereIn('status', ['pending', 'held'])
            ->sum('coins_amount');
    }
    
    /**
     * Check if order can be confirmed (supplier has enough coins).
     */
    public function canBeConfirmed(): bool
    {
        $supplierStore = $this->supplierStore;
        if (!$supplierStore || !$supplierStore->user || !$supplierStore->user->plan) {
            return false;
        }
        
        $plan = $supplierStore->user->plan;
        if (!$plan->usesCoinsSystem()) {
            return false;
        }
        
        // Required coins for order confirmation
        $coinsPerOrder = $plan->getCoinsPerOrder();
        
        // Required coins for profit (held coins)
        $totalPendingCoins = $this->getTotalPendingCoins();
        
        // Total required coins = coins_per_order + profit_coins
        $totalRequiredCoins = $coinsPerOrder + $totalPendingCoins;
        
        // Available coins = balance - held coins (already held for other orders)
        $supplierBalance = $supplierStore->coins_balance ?? 0;
        $supplierHeld = $supplierStore->held_coins ?? 0;
        $availableBalance = $supplierBalance - $supplierHeld;
        
        return $availableBalance >= $totalRequiredCoins;
    }

    // ==========================================
    // SIDEUP INTEGRATION METHODS
    // ==========================================

    /**
     * Check if dropshipping order is synced with SideUp
     */
    public function isSyncedWithSideup(): bool
    {
        return !empty($this->sideup_order_id) || !empty($this->sideup_shipment_code);
    }

    /**
     * Check if dropshipping order can be synced with SideUp
     * Orders must be confirmed and not already synced
     */
    public function canSyncWithSideup(): bool
    {
        return $this->status === 'confirmed' 
            && !$this->isSyncedWithSideup();
    }

    /**
     * Check if SideUp order can be cancelled
     */
    public function canCancelSideupOrder(): bool
    {
        return $this->isSyncedWithSideup() 
            && in_array($this->sideup_status, ['to_be_assigned', 'to_be_picked']);
    }

    /**
     * Get the SideUp status label
     */
    public function getSideupStatusLabelAttribute(): ?string
    {
        $statusLabels = [
            'to_be_assigned' => 'To Be Assigned',
            'to_be_picked' => 'To Be Picked Up',
            'picked_up' => 'Picked Up',
            'in_transit' => 'In Transit',
            'out_for_delivery' => 'Out for Delivery',
            'delivered' => 'Delivered',
            'returned' => 'Returned',
            'cancelled' => 'Cancelled',
        ];

        return $statusLabels[$this->sideup_status] ?? $this->sideup_status;
    }

    /**
     * Get customer delivery address from the main order
     */
    public function getCustomerAddressAttribute(): array
    {
        $order = $this->order;
        if (!$order) {
            return [];
        }

        return [
            'name' => trim($order->customer_first_name . ' ' . $order->customer_last_name),
            'phone' => $order->customer_phone ?? $order->whatsapp_number,
            'address' => $order->shipping_address,
            'city' => $order->shipping_city,
            'state' => $order->shipping_state,
            'postal_code' => $order->shipping_postal_code,
            'country' => $order->shipping_country,
        ];
    }

    /**
     * Scope to filter orders synced with SideUp
     */
    public function scopeSideupSynced($query)
    {
        return $query->whereNotNull('sideup_order_id');
    }

    /**
     * Scope to filter orders not synced with SideUp
     */
    public function scopeSideupNotSynced($query)
    {
        return $query->whereNull('sideup_order_id');
    }
}
