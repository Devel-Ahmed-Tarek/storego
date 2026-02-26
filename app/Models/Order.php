<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number',
        'store_id',
        'customer_id',
        'session_id',
        'status',
        'payment_status',
        'customer_email',
        'customer_phone',
        'whatsapp_number',
        'customer_first_name',
        'customer_last_name',
        'shipping_address',
        'shipping_city',
        'shipping_state',
        'shipping_postal_code',
        'shipping_country',
        'billing_address',
        'billing_city',
        'billing_state',
        'billing_postal_code',
        'billing_country',
        'subtotal',
        'tax_amount',
        'shipping_amount',
        'discount_amount',
        'total_amount',
        'payment_method',
        'payment_gateway',
        'payment_transaction_id',
        'payment_details',
        'shipping_method_id',
        'tracking_number',
        'shipped_at',
        'delivered_at',
        'notes',
        'coupon_code',
        'coupon_discount',
        'coins_used',
        'coins_cost',
        // SideUp Integration Fields
        'sideup_order_id',
        'sideup_shipment_code',
        'sideup_tracking_code',
        'sideup_status',
        'sideup_courier',
        'is_international_shipping',
        'sideup_synced_at',
        // Customer selected shipping (from checkout)
        'selected_courier_id',
        'selected_courier_name',
        'selected_shipping_price',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'shipping_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'coupon_discount' => 'decimal:2',
        'payment_details' => 'array',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'coins_used' => 'integer',
        'coins_cost' => 'decimal:2',
        // SideUp fields
        'sideup_order_id' => 'integer',
        'is_international_shipping' => 'boolean',
        'sideup_synced_at' => 'datetime',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(Shipping::class, 'shipping_method_id');
    }

    /**
     * Get the coin transaction for this order.
     */
    public function coinTransaction()
    {
        return $this->hasOne(CoinTransaction::class);
    }

    public static function generateOrderNumber(): string
    {
        do {
            $orderNumber = 'ORD-' . strtoupper(uniqid());
        } while (self::where('order_number', $orderNumber)->exists());

        return $orderNumber;
    }
    
    /**
     * Check if order is awaiting payment
     */
    public function isAwaitingPayment(): bool
    {
        return $this->payment_status === 'awaiting_payment';
    }
    
    /**
     * Check if order payment is completed
     */
    public function isPaymentCompleted(): bool
    {
        return $this->payment_status === 'paid';
    }
    
    /**
     * Check if order can be processed for payment
     */
    public function canProcessPayment(): bool
    {
        return in_array($this->payment_status, ['pending', 'awaiting_payment']);
    }

    // ==========================================
    // SIDEUP INTEGRATION METHODS
    // ==========================================

    /**
     * Check if order is synced with SideUp
     */
    public function isSyncedWithSideup(): bool
    {
        return !empty($this->sideup_order_id) || !empty($this->sideup_shipment_code);
    }

    /**
     * Check if order can be synced with SideUp
     * Orders can be synced if:
     * - Payment is completed (Stripe, PayPal, etc.)
     * - OR payment method is COD (Cash on Delivery)
     * - OR order status is processing/confirmed
     * AND order is not already synced
     */
    public function canSyncWithSideup(): bool
    {
        // Allow shipping for COD orders (payment happens on delivery)
        $isCOD = strtolower($this->payment_method) === 'cod';
        
        // Allow shipping if payment completed OR it's COD OR status allows it
        $canShip = $this->isPaymentCompleted() 
            || $isCOD 
            || in_array($this->status, ['processing', 'confirmed']);
        
        return $canShip 
            && !$this->isSyncedWithSideup()
            && in_array($this->status, ['pending', 'processing', 'confirmed']);
    }

    /**
     * Check if SideUp order can be cancelled
     * Only orders with status 'to_be_assigned' or 'to_be_picked' can be cancelled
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

    /**
     * Scope to filter orders by SideUp status
     */
    public function scopeSideupStatus($query, $status)
    {
        return $query->where('sideup_status', $status);
    }

    /**
     * Get customer full name
     */
    public function getCustomerFullNameAttribute(): string
    {
        return trim($this->customer_first_name . ' ' . $this->customer_last_name);
    }
}