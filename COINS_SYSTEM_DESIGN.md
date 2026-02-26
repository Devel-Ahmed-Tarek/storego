# نظام الكوينز (Coins System) - التصميم والتنفيذ

## 📊 الرسم التخطيطي (Architecture Diagram)

```
┌─────────────────────────────────────────────────────────────────┐
│                    نظام الكوينز (Coins System)                  │
└─────────────────────────────────────────────────────────────────┘

┌─────────────────┐
│   Plan (الخطة)   │
│                 │
│ - coins_amount  │──┐
│ - coins_per_order│ │
│ - enable_coins  │ │
└─────────────────┘ │
                    │
                    │
┌─────────────────┐ │      ┌──────────────────┐
│   Store (المتجر) │ │      │ CoinTransaction   │
│                 │ │      │ (معاملات الكوينز) │
│ - coins_balance │◄┼──────│                  │
│ - total_coins   │ │      │ - store_id        │
│ - used_coins    │ │      │ - order_id        │
└─────────────────┘ │      │ - coins_amount    │
                    │      │ - type (debit/credit)│
                    │      │ - description     │
                    │      │ - created_at      │
                    │      └──────────────────┘
                    │
┌─────────────────┐ │
│  Order (الطلب)   │ │
│                 │ │
│ - coins_used   │◄┼──────┐
│ - coins_cost    │ │      │
└─────────────────┘ │      │
                    │      │
                    │      │
┌──────────────────────────────────────────────────────────────┐
│              CoinService (خدمة إدارة الكوينز)                │
│                                                              │
│  + deductCoins(store, order, amount)                        │
│  + addCoins(store, amount, description)                     │
│  + checkCoinsBalance(store, requiredAmount)                 │
│  + getCoinsHistory(store)                                   │
│  + initializeStoreCoins(store, plan)                        │
└──────────────────────────────────────────────────────────────┘

┌──────────────────────────────────────────────────────────────┐
│         CheckCoinsMiddleware (التحقق من الكوينز)              │
│                                                              │
│  - يتحقق من رصيد الكوينز قبل إنشاء الطلب                      │
│  - يمنع إنشاء الطلب إذا لم يكن هناك كوينز كافية              │
└──────────────────────────────────────────────────────────────┘
```

## 🔄 تدفق العمل (Workflow)

### 1. عند إنشاء المتجر:
```
User creates Store
    ↓
Check Plan → has enable_coins?
    ↓ YES
Initialize Store Coins
    ↓
Store.coins_balance = Plan.coins_amount
Store.total_coins = Plan.coins_amount
Store.used_coins = 0
    ↓
Create CoinTransaction (credit, initial)
```

### 2. عند إنشاء الطلب:
```
Customer places Order
    ↓
Check Store.coins_balance
    ↓
Is balance >= Plan.coins_per_order?
    ↓ YES                    ↓ NO
Deduct Coins            Show Error
    ↓                      ↓
Store.coins_balance -= coins_per_order
Store.used_coins += coins_per_order
    ↓
Create CoinTransaction (debit, order)
    ↓
Create Order with coins_used
    ↓
Order Status = completed
```

### 3. عند شراء كوينز إضافية:
```
User purchases Coins
    ↓
Process Payment
    ↓
Add Coins to Store
    ↓
Store.coins_balance += purchased_amount
Store.total_coins += purchased_amount
    ↓
Create CoinTransaction (credit, purchase)
```

## 📋 الجداول المطلوبة (Database Schema)

### 1. تحديث جدول `plans`:
```sql
ALTER TABLE plans ADD COLUMN enable_coins BOOLEAN DEFAULT 0;
ALTER TABLE plans ADD COLUMN coins_amount INT DEFAULT 0;
ALTER TABLE plans ADD COLUMN coins_per_order INT DEFAULT 1;
```

### 2. تحديث جدول `stores`:
```sql
ALTER TABLE stores ADD COLUMN coins_balance INT DEFAULT 0;
ALTER TABLE stores ADD COLUMN total_coins INT DEFAULT 0;
ALTER TABLE stores ADD COLUMN used_coins INT DEFAULT 0;
```

### 3. تحديث جدول `orders`:
```sql
ALTER TABLE orders ADD COLUMN coins_used INT DEFAULT 0;
ALTER TABLE orders ADD COLUMN coins_cost DECIMAL(10,2) DEFAULT 0;
```

### 4. إنشاء جدول `coin_transactions`:
```sql
CREATE TABLE coin_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    store_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NULL,
    coins_amount INT NOT NULL,
    type ENUM('credit', 'debit') NOT NULL,
    description TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    
    INDEX idx_store_id (store_id),
    INDEX idx_order_id (order_id),
    INDEX idx_type (type),
    INDEX idx_created_at (created_at)
);
```

## 🎯 الملفات المطلوبة

### 1. Migration Files:
- `add_coins_to_plans_table.php`
- `add_coins_to_stores_table.php`
- `add_coins_to_orders_table.php`
- `create_coin_transactions_table.php`

### 2. Models:
- `CoinTransaction.php` (جديد)

### 3. Services:
- `CoinService.php` (جديد)

### 4. Middleware:
- `CheckCoinsBalance.php` (جديد)

### 5. Controllers:
- `CoinController.php` (جديد) - لإدارة الكوينز
- تحديث `OrderController.php` - لخصم الكوينز

### 6. Frontend Components:
- `CoinsBalance.vue` / `CoinsBalance.tsx` - عرض رصيد الكوينز
- `CoinsHistory.vue` / `CoinsHistory.tsx` - سجل المعاملات
- `PurchaseCoins.vue` / `PurchaseCoins.tsx` - شراء كوينز

## 🔧 التنفيذ التفصيلي

### 1. CoinService Methods:

```php
class CoinService
{
    /**
     * خصم كوينز من المتجر عند إنشاء طلب
     */
    public function deductCoinsForOrder(Store $store, Order $order, int $coinsPerOrder): bool
    
    /**
     * إضافة كوينز للمتجر
     */
    public function addCoins(Store $store, int $amount, string $description, ?User $user = null): bool
    
    /**
     * التحقق من رصيد الكوينز
     */
    public function hasEnoughCoins(Store $store, int $requiredAmount): bool
    
    /**
     * الحصول على رصيد الكوينز
     */
    public function getBalance(Store $store): int
    
    /**
     * تهيئة الكوينز للمتجر عند الإنشاء
     */
    public function initializeStoreCoins(Store $store, Plan $plan): bool
    
    /**
     * الحصول على سجل المعاملات
     */
    public function getTransactionHistory(Store $store, int $limit = 50): Collection
}
```

### 2. CheckCoinsBalance Middleware:

```php
class CheckCoinsBalance
{
    public function handle(Request $request, Closure $next)
    {
        // التحقق من الكوينز قبل إنشاء الطلب
        // إذا لم يكن هناك كوينز كافية، منع إنشاء الطلب
    }
}
```

### 3. تحديث OrderController:

```php
// في Store/OrderController.php
public function placeOrder(Request $request)
{
    // ... الكود الحالي ...
    
    // التحقق من الكوينز
    $plan = $store->user->plan;
    if ($plan->enable_coins) {
        $coinService = app(CoinService::class);
        if (!$coinService->hasEnoughCoins($store, $plan->coins_per_order)) {
            return back()->with('error', 'لا يوجد رصيد كوينز كافي');
        }
        
        // خصم الكوينز
        $coinService->deductCoinsForOrder($store, $order, $plan->coins_per_order);
    }
    
    // ... باقي الكود ...
}
```

## 📊 واجهة المستخدم (UI Components)

### 1. Dashboard Widget:
- عرض رصيد الكوينز الحالي
- عدد الكوينز المستخدمة
- عدد الكوينز المتبقية
- زر شراء كوينز إضافية

### 2. Coins Management Page:
- جدول بجميع المعاملات
- فلترة حسب النوع (credit/debit)
- فلترة حسب التاريخ
- إحصائيات (إجمالي، مستخدم، متبقي)

### 3. Order Details:
- عرض عدد الكوينز المستخدمة في الطلب
- رابط لمعاملة الكوينز

## ⚙️ الإعدادات (Settings)

### في Plan Settings:
- ✅ تفعيل/تعطيل نظام الكوينز
- عدد الكوينز الممنوحة عند الاشتراك
- عدد الكوينز المطلوبة لكل طلب
- سعر الكوينز الإضافية (إن وجد)

### في Store Settings:
- عرض رصيد الكوينز
- إشعارات عند نفاد الكوينز
- إعدادات إعادة الشحن التلقائي

## 🔔 الإشعارات (Notifications)

1. **عند نفاد الكوينز**: إشعار للمستخدم
2. **عند شراء كوينز**: تأكيد الشراء
3. **عند خصم الكوينز**: إشعار لكل طلب
4. **تحذير قبل النفاد**: عند وصول الرصيد لـ 10% أو أقل

## 📈 التقارير (Reports)

1. **تقرير استهلاك الكوينز**: شهري/سنوي
2. **تقرير المعاملات**: جميع المعاملات مع التفاصيل
3. **تقرير الطلبات**: الطلبات التي استخدمت كوينز

## 🎨 مثال على الاستخدام

### Scenario 1: متجر جديد
```
1. المستخدم يشترك في خطة "Premium" (1000 كوينز)
2. يتم إنشاء متجر جديد
3. المتجر يحصل على 1000 كوينز تلقائياً
4. كل طلب يخصم 5 كوينز
5. يمكن للمستخدم شراء كوينز إضافية عند الحاجة
```

### Scenario 2: نفاد الكوينز
```
1. رصيد الكوينز = 3
2. كل طلب يحتاج 5 كوينز
3. المستخدم يحاول إنشاء طلب
4. النظام يمنع إنشاء الطلب
5. يظهر رسالة: "رصيد الكوينز غير كافي. يرجى شراء كوينز إضافية"
```

## ✅ Checklist للتنفيذ

- [ ] إنشاء Migrations
- [ ] إنشاء CoinTransaction Model
- [ ] إنشاء CoinService
- [ ] إنشاء CheckCoinsBalance Middleware
- [ ] تحديث Store Model
- [ ] تحديث Plan Model
- [ ] تحديث Order Model
- [ ] تحديث OrderController
- [ ] إنشاء CoinController
- [ ] إنشاء Frontend Components
- [ ] إضافة Routes
- [ ] إضافة Permissions
- [ ] إضافة Translations
- [ ] إضافة Tests
- [ ] تحديث Documentation
