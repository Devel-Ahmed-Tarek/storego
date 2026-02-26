<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DropshippingPendingCoin extends Model
{
    protected $fillable = [
        'dropshipping_order_id',
        'reseller_store_id',
        'coins_amount',
        'type',
        'status',
        'released_at',
    ];
    
    protected $casts = [
        'coins_amount' => 'integer',
        'released_at' => 'datetime',
    ];
    
    /**
     * Get the dropshipping order.
     */
    public function dropshippingOrder(): BelongsTo
    {
        return $this->belongsTo(DropshippingOrder::class);
    }
    
    /**
     * Get the reseller store.
     */
    public function resellerStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'reseller_store_id');
    }
    
    /**
     * Release pending coins: Transfer from supplier (س) to reseller (ص)
     */
    public function release(): bool
    {
        // Can only release if status is 'pending' or 'held'
        if (!in_array($this->status, ['pending', 'held'])) {
            return false;
        }
        
        $resellerStore = $this->resellerStore; // ص (التاجر)
        $dropshippingOrder = $this->dropshippingOrder;
        $supplierStore = $dropshippingOrder->supplierStore; // س (المورد)
        
        if (!$resellerStore || !$supplierStore) {
            return false;
        }
        
        // If coins were held, release them from supplier's held_coins
        if ($this->status === 'held') {
            // Release from supplier's held_coins
            $supplierHeld = $supplierStore->held_coins ?? 0;
            $newSupplierHeld = max(0, $supplierHeld - $this->coins_amount);
            $supplierStore->update(['held_coins' => $newSupplierHeld]);
            
            // Create debit transaction for supplier (coins were deducted earlier)
            \App\Models\CoinTransaction::create([
                'store_id' => $supplierStore->id,
                'order_id' => $dropshippingOrder->order_id ?? null,
                'coins_amount' => $this->coins_amount,
                'type' => 'debit',
                'description' => "تحويل كوينز ربحية للتاجر - طلب دروب شيبنج #{$dropshippingOrder->order_id}",
            ]);
        }
        
        // Transfer coins to reseller (ص) - these are profit coins for reseller
        $resellerStore->increment('coins_balance', $this->coins_amount);
        $resellerStore->increment('total_coins', $this->coins_amount);
        
        // Update status
        $this->status = 'released';
        $this->released_at = now();
        $this->save();
        
        // Create credit transaction for reseller (profit coins received)
        \App\Models\CoinTransaction::create([
            'store_id' => $resellerStore->id,
            'order_id' => $dropshippingOrder->order_id ?? null,
            'coins_amount' => $this->coins_amount,
            'type' => 'credit',
            'description' => "كوينز ربحية من دروب شيبنج - طلب #{$dropshippingOrder->order_id}",
        ]);
        
        return true;
    }
    
    /**
     * Cancel pending coins.
     */
    public function cancel(): bool
    {
        if ($this->status !== 'pending') {
            return false;
        }
        
        $this->status = 'cancelled';
        $this->save();
        
        return true;
    }
}
