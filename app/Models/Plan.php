<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = [
        'name',
        'price',
        'yearly_price',
        'duration',
        'description',
        'max_stores',
        'max_users_per_store',
        'max_products_per_store',
        'themes',
        'enable_custdomain',
        'enable_custsubdomain',
        'enable_branding',
        'pwa_business',
        'enable_chatgpt',
        'enable_custom_pages',
        'enable_blog',
        'enable_shipping_method',
        'storage_limit',
        'is_trial',
        'trial_day',
        'is_plan_enable',
        'is_default',
        'module',
        // Coins Settings
        'enable_coins',
        'coins_amount',
        'coins_per_order',
        // Dropshipping Settings
        'enable_dropshipping',
        // AI Product Creator Settings
        'enable_ai_product_creator',
    ];

    protected $casts = [
        'themes' => 'array',
        'module' => 'array',
        'is_default' => 'boolean',
        'price' => 'float',
        'yearly_price' => 'float',
        'enable_coins' => 'boolean',
        'coins_amount' => 'integer',
        'coins_per_order' => 'integer',
        'enable_dropshipping' => 'boolean',
        'enable_ai_product_creator' => 'boolean',
    ];

    /**
     * Get the default plan
     *
     * @return Plan|null
     */
    public static function getDefaultPlan()
    {
        return self::where('is_default', true)->first();
    }

    /**
     * Check if the plan is the default plan
     *
     * @return bool
     */
    public function isDefault()
    {
        return (bool) $this->is_default;
    }

    /**
     * Get the price based on billing cycle
     *
     * @param string $cycle 'monthly' or 'yearly'
     * @return float
     */
    public function getPriceForCycle($cycle = 'monthly')
    {
        if ($cycle === 'yearly' && $this->yearly_price) {
            return $this->yearly_price;
        }

        return $this->price;
    }

    /**
     * Get users subscribed to this plan
     */
    public function users()
    {
        return $this->hasMany(User::class);
    }

    /**
     * Check if this plan uses coins system
     *
     * @return bool
     */
    public function usesCoinsSystem(): bool
    {
        return (bool) $this->enable_coins;
    }

    /**
     * Get coins per order (returns 0 if coins system is disabled)
     *
     * @return int
     */
    public function getCoinsPerOrder(): int
    {
        if (!$this->usesCoinsSystem()) {
            return 0;
        }

        return $this->coins_per_order ?? 1;
    }

    /**
     * Get initial coins amount (returns 0 if coins system is disabled)
     *
     * @return int
     */
    public function getInitialCoins(): int
    {
        if (!$this->usesCoinsSystem()) {
            return 0;
        }

        return $this->coins_amount ?? 0;
    }

    /**
     * Check if this plan supports dropshipping
     *
     * @return bool
     */
    public function supportsDropshipping(): bool
    {
        // الشرط الأساسي: enable_coins = true (مطلوب)
        // enable_dropshipping يكون feature إضافي (اختياري)
        // إذا كانت الخطة تدعم الكوينز، تدعم Dropshipping تلقائياً
        if (!$this->usesCoinsSystem()) {
            return false;
        }

        // إذا enable_dropshipping موجود ومفعل (true)، نستخدمه
        // إذا كان false صراحة، نمنع Dropshipping
        // إذا كان null أو غير موجود، نعتبر أن enable_coins كافي
        if ($this->enable_dropshipping === false) {
            return false;
        }

        // إذا كان true أو null، نعتبر أن enable_coins كافي
        return true;
    }
}
