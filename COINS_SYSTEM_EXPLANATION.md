# شرح نظام الكوينز - Coins System Explanation

## 🎯 الفكرة الأساسية

النظام يدعم **نوعين من الخطط**:

### 1. خطط نظام الكوينز (Coins-Based Plans)
- `enable_coins = true`
- كل متجر يحصل على عدد معين من الكوينز عند الاشتراك
- كل طلب يخصم عدد معين من الكوينز
- **سعر الكوينز لكل طلب يحدده الادمن** حسب الميزات في الخطة

### 2. خطط النظام العادي (Regular Plans)
- `enable_coins = false`
- تعمل بالنظام العادي بدون كوينز
- الطلبات تعمل بشكل طبيعي بدون خصم كوينز

---

## 📊 مثال عملي

### Scenario 1: خطة كوينز أساسية (Basic Coins Plan)

```php
Plan::create([
    'name' => 'Basic Coins Plan',
    'enable_coins' => true,           // ✅ تستخدم الكوينز
    'coins_amount' => 500,            // 500 كوينز عند الاشتراك
    'coins_per_order' => 3,           // 3 كوينز لكل طلب (سعر منخفض)
    'max_stores' => 1,
    'max_products_per_store' => 50,
    // ميزات محدودة → سعر كوينز منخفض
]);
```

**النتيجة**: 
- المتجر يحصل على 500 كوينز
- كل طلب يخصم 3 كوينز
- يمكن عمل ~166 طلب قبل نفاد الكوينز

---

### Scenario 2: خطة كوينز متقدمة (Premium Coins Plan)

```php
Plan::create([
    'name' => 'Premium Coins Plan',
    'enable_coins' => true,           // ✅ تستخدم الكوينز
    'coins_amount' => 2000,          // 2000 كوينز عند الاشتراك
    'coins_per_order' => 2,          // 2 كوينز لكل طلب (سعر أقل!)
    'max_stores' => 5,
    'max_products_per_store' => 500,
    'enable_custdomain' => 'on',      // ميزات متقدمة
    'pwa_business' => 'on',
    'enable_chatgpt' => 'on',
    // ميزات متقدمة → سعر كوينز أقل (مكافأة)
]);
```

**النتيجة**: 
- المتجر يحصل على 2000 كوينز
- كل طلب يخصم 2 كوينز فقط (أقل لأن الخطة متقدمة)
- يمكن عمل 1000 طلب قبل نفاد الكوينز

---

### Scenario 3: خطة عادية بدون كوينز (Regular Plan)

```php
Plan::create([
    'name' => 'Regular Plan',
    'enable_coins' => false,          // ❌ لا تستخدم الكوينز
    'coins_amount' => 0,             // لا يوجد كوينز
    'coins_per_order' => 0,          // لا يوجد خصم
    'max_stores' => 3,
    'max_products_per_store' => 100,
    // تعمل بالنظام العادي
]);
```

**النتيجة**: 
- المتجر لا يحصل على كوينز
- الطلبات تعمل بشكل طبيعي بدون خصم كوينز
- النظام يتجاهل الكوينز تماماً

---

## 🔄 كيف يعمل النظام

### عند إنشاء متجر جديد:

```php
// في Store Model boot()
static::created(function ($store) {
    $plan = $store->user->plan;
    
    // التحقق من نوع الخطة
    if ($plan && $plan->enable_coins) {
        // ✅ خطة كوينز → إضافة الكوينز
        $coinService = app(CoinService::class);
        $coinService->initializeStoreCoins($store, $plan);
        // المتجر يحصل على plan->coins_amount كوينز
    } else {
        // ❌ خطة عادية → لا شيء
        // المتجر يعمل بالنظام العادي
    }
});
```

### عند إنشاء طلب:

```php
// في OrderController
public function placeOrder(Request $request) {
    $store = Store::find($request->store_id);
    $plan = $store->user->plan;
    
    // إنشاء الطلب أولاً
    $order = $this->orderService->createOrder($orderData, $cartItems);
    
    // التحقق من نوع الخطة
    if ($plan && $plan->enable_coins) {
        // ✅ خطة كوينز → خصم الكوينز
        $coinsPerOrder = $plan->coins_per_order; // السعر الذي حدده الادمن
        
        // التحقق من الرصيد
        if (!$this->coinService->hasEnoughCoins($store, $coinsPerOrder)) {
            // إلغاء الطلب
            $this->orderService->cancelOrder($order);
            return back()->withErrors(['coins' => 'رصيد الكوينز غير كافي']);
        }
        
        // خصم الكوينز
        $this->coinService->deductCoinsForOrder($store, $order, $coinsPerOrder);
    } else {
        // ❌ خطة عادية → لا شيء
        // الطلب يعمل بشكل طبيعي
    }
}
```

---

## 💡 كيف يحدد الادمن سعر الكوينز؟

### في صفحة إدارة الخطط:

```php
// في PlanController أو في واجهة Admin
Plan::create([
    'name' => 'My Coins Plan',
    'enable_coins' => true,
    
    // الادمن يحدد:
    'coins_amount' => 1000,        // عدد الكوينز عند الاشتراك
    'coins_per_order' => 5,        // سعر الكوينز لكل طلب
    
    // حسب الميزات:
    // - خطة بسيطة → coins_per_order = 5 أو 10
    // - خطة متوسطة → coins_per_order = 3 أو 5
    // - خطة متقدمة → coins_per_order = 1 أو 2 (مكافأة)
]);
```

### مثال على التدرج:

| نوع الخطة | الميزات | coins_amount | coins_per_order | السبب |
|-----------|---------|--------------|-----------------|-------|
| Basic | محدودة | 500 | 5 | سعر عادي |
| Standard | متوسطة | 1000 | 3 | سعر أقل (مكافأة) |
| Premium | متقدمة | 2000 | 2 | سعر أقل جداً (مكافأة أكبر) |
| Enterprise | كاملة | 5000 | 1 | سعر رمزي (مكافأة كبيرة) |

---

## 🔍 التحقق من نوع الخطة

### في الكود:

```php
// طريقة 1: التحقق المباشر
if ($plan->enable_coins) {
    // خطة كوينز
} else {
    // خطة عادية
}

// طريقة 2: استخدام Helper Method (يمكن إضافتها)
public function usesCoinsSystem(): bool
{
    return $this->plan && $this->plan->enable_coins;
}
```

### في Frontend:

```tsx
// في React Component
{plan?.enable_coins ? (
    <CoinsBalanceWidget store={store} plan={plan} />
) : (
    <RegularPlanWidget plan={plan} />
)}
```

---

## 📋 جدول المقارنة

| الميزة | خطة الكوينز | الخطة العادية |
|--------|-------------|---------------|
| `enable_coins` | `true` | `false` |
| `coins_amount` | عدد معين (مثلاً 1000) | 0 |
| `coins_per_order` | عدد معين (مثلاً 5) | 0 |
| عند إنشاء متجر | يحصل على كوينز | لا شيء |
| عند إنشاء طلب | يخصم كوينز | لا شيء |
| نفاد الكوينز | يمنع إنشاء الطلب | لا يؤثر |
| شراء كوينز | متاح | غير متاح |

---

## 🎯 القواعد الأساسية

### 1. كل خطة مستقلة
- كل خطة لها `coins_per_order` خاص بها
- الادمن يحدد السعر حسب الميزات
- يمكن أن يكون هناك خطط متعددة بنظام الكوينز بأسعار مختلفة

### 2. التحقق التلقائي
- النظام يتحقق تلقائياً من `enable_coins`
- إذا كان `false` → يتجاهل الكوينز تماماً
- إذا كان `true` → يعمل بنظام الكوينز

### 3. المرونة
- يمكن للادمن إنشاء خطط كوينز بأسعار مختلفة
- يمكن للادمن إنشاء خطط عادية بدون كوينز
- يمكن المزج بين النوعين

---

## 💻 مثال على الكود الكامل

### إنشاء خطط مختلفة:

```php
// خطة كوينز أساسية
Plan::create([
    'name' => 'Starter Coins',
    'enable_coins' => true,
    'coins_amount' => 500,
    'coins_per_order' => 5,  // سعر عادي
]);

// خطة كوينز متقدمة
Plan::create([
    'name' => 'Pro Coins',
    'enable_coins' => true,
    'coins_amount' => 2000,
    'coins_per_order' => 2,  // سعر أقل (مكافأة)
]);

// خطة عادية
Plan::create([
    'name' => 'Regular',
    'enable_coins' => false,  // لا كوينز
    'coins_amount' => 0,
    'coins_per_order' => 0,
]);
```

### استخدام النظام:

```php
// في OrderController
$store = Store::find($storeId);
$plan = $store->user->plan;

// التحقق من نوع الخطة
if ($plan && $plan->enable_coins) {
    // خطة كوينز
    $coinsPerOrder = $plan->coins_per_order; // السعر الذي حدده الادمن
    
    if ($this->coinService->hasEnoughCoins($store, $coinsPerOrder)) {
        $this->coinService->deductCoinsForOrder($store, $order, $coinsPerOrder);
    } else {
        // منع الطلب
    }
} else {
    // خطة عادية - لا شيء
    // الطلب يعمل بشكل طبيعي
}
```

---

## ✅ الخلاصة

1. **نظام مختلط**: بعض الخطط تستخدم الكوينز وبعضها لا
2. **سعر مرن**: كل خطة كوينز لها `coins_per_order` خاص بها
3. **تحديد الادمن**: الادمن يحدد السعر حسب الميزات
4. **تحقق تلقائي**: النظام يتحقق من `enable_coins` تلقائياً
5. **مرونة كاملة**: يمكن المزج بين النوعين بحرية

---

**النتيجة**: نظام مرن يدعم خطط كوينز بأسعار مختلفة وخطط عادية بدون كوينز! 🎉
