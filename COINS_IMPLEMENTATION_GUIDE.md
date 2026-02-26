# دليل تنفيذ نظام الكوينز - خطوة بخطوة

## 📋 الخطوات المطلوبة للتنفيذ

### 1. تشغيل Migrations

```bash
php artisan migrate
```

سيتم إنشاء/تحديث الجداول التالية:
- `plans` - إضافة حقول الكوينز
- `stores` - إضافة حقول الكوينز
- `orders` - إضافة حقول الكوينز
- `coin_transactions` - جدول جديد للمعاملات

### 2. تحديث ملف `app/Http/Kernel.php` (إن وجد)

إذا كنت تستخدم Laravel 11+، لا حاجة لتحديث Kernel.php. Middleware يتم تسجيله تلقائياً.

### 3. إضافة Routes (تم بالفعل)

تم إضافة Routes في `routes/web.php`:
- `GET /coins` - صفحة إدارة الكوينز
- `POST /coins/purchase` - شراء كوينز
- `GET /api/coins/balance` - API للحصول على الرصيد
- `GET /api/coins/transactions` - API للحصول على المعاملات

### 4. تحديث OrderController (تم بالفعل)

تم تحديث `app/Http/Controllers/Store/OrderController.php` لخصم الكوينز تلقائياً عند إنشاء الطلب.

### 5. إضافة Permissions

أضف الصلاحيات التالية في Seeder أو يدوياً:

```php
// في database/seeders/PermissionSeeder.php أو ملف مشابه
Permission::create(['name' => 'view-coins']);
Permission::create(['name' => 'manage-coins']);
Permission::create(['name' => 'purchase-coins']);
```

### 6. تحديث Plan Seeder

عند إنشاء خطط جديدة، يمكنك إضافة:

```php
Plan::create([
    'name' => 'Premium Plan',
    'enable_coins' => true,
    'coins_amount' => 1000,  // 1000 كوينز عند الاشتراك
    'coins_per_order' => 5,  // 5 كوينز لكل طلب
    // ... باقي الحقول
]);
```

### 7. إنشاء Frontend Components

#### ملف: `resources/js/Pages/coins/index.tsx`

```tsx
import React from 'react';
import { Head, usePage } from '@inertiajs/react';
import Layout from '@/Layouts/Layout';

export default function CoinsIndex() {
    const { store, plan, statistics, transactions } = usePage().props;

    return (
        <Layout>
            <Head title="إدارة الكوينز" />
            
            <div className="container mx-auto px-4 py-8">
                <h1 className="text-3xl font-bold mb-6">إدارة الكوينز</h1>
                
                {/* إحصائيات */}
                <div className="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8">
                    <div className="bg-white p-6 rounded-lg shadow">
                        <h3 className="text-gray-500 text-sm mb-2">الرصيد الحالي</h3>
                        <p className="text-3xl font-bold text-blue-600">{statistics.balance}</p>
                    </div>
                    
                    <div className="bg-white p-6 rounded-lg shadow">
                        <h3 className="text-gray-500 text-sm mb-2">إجمالي الكوينز</h3>
                        <p className="text-3xl font-bold text-green-600">{statistics.total_coins}</p>
                    </div>
                    
                    <div className="bg-white p-6 rounded-lg shadow">
                        <h3 className="text-gray-500 text-sm mb-2">المستخدمة</h3>
                        <p className="text-3xl font-bold text-red-600">{statistics.used_coins}</p>
                    </div>
                    
                    <div className="bg-white p-6 rounded-lg shadow">
                        <h3 className="text-gray-500 text-sm mb-2">لكل طلب</h3>
                        <p className="text-3xl font-bold text-purple-600">{plan.coins_per_order}</p>
                    </div>
                </div>
                
                {/* زر شراء كوينز */}
                <div className="mb-6">
                    <button className="bg-blue-600 text-white px-6 py-3 rounded-lg hover:bg-blue-700">
                        شراء كوينز إضافية
                    </button>
                </div>
                
                {/* جدول المعاملات */}
                <div className="bg-white rounded-lg shadow overflow-hidden">
                    <table className="min-w-full divide-y divide-gray-200">
                        <thead className="bg-gray-50">
                            <tr>
                                <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">
                                    التاريخ
                                </th>
                                <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">
                                    النوع
                                </th>
                                <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">
                                    الكمية
                                </th>
                                <th className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase">
                                    الوصف
                                </th>
                            </tr>
                        </thead>
                        <tbody className="bg-white divide-y divide-gray-200">
                            {transactions.map((transaction) => (
                                <tr key={transaction.id}>
                                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                        {new Date(transaction.created_at).toLocaleDateString('ar')}
                                    </td>
                                    <td className="px-6 py-4 whitespace-nowrap">
                                        <span className={`px-2 py-1 text-xs rounded-full ${
                                            transaction.type === 'credit' 
                                                ? 'bg-green-100 text-green-800' 
                                                : 'bg-red-100 text-red-800'
                                        }`}>
                                            {transaction.type === 'credit' ? 'إضافة' : 'خصم'}
                                        </span>
                                    </td>
                                    <td className="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        {transaction.coins_amount}
                                    </td>
                                    <td className="px-6 py-4 text-sm text-gray-500">
                                        {transaction.description}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </Layout>
    );
}
```

### 8. إضافة Widget في Dashboard

في `resources/js/Pages/Dashboard.tsx`:

```tsx
// إضافة widget لعرض رصيد الكوينز
{plan?.enable_coins && (
    <div className="bg-white p-6 rounded-lg shadow">
        <h3 className="text-lg font-semibold mb-4">رصيد الكوينز</h3>
        <div className="flex items-center justify-between">
            <div>
                <p className="text-3xl font-bold text-blue-600">{store.coins_balance}</p>
                <p className="text-sm text-gray-500">لكل طلب: {plan.coins_per_order} كوينز</p>
            </div>
            <Link 
                href={route('coins.index')} 
                className="text-blue-600 hover:text-blue-700"
            >
                إدارة الكوينز →
            </Link>
        </div>
    </div>
)}
```

### 9. تحديث صفحة إنشاء الطلب

في صفحة Checkout، أضف تحذير إذا كان الرصيد منخفض:

```tsx
// في resources/js/Pages/Store/Checkout.tsx
useEffect(() => {
    if (plan?.enable_coins && store?.coins_balance < plan.coins_per_order) {
        // عرض تحذير
        toast.error('رصيد الكوينز غير كافي لإتمام الطلب');
    }
}, [plan, store]);
```

### 10. إضافة Translations

في `resources/lang/ar/coins.php`:

```php
return [
    'title' => 'إدارة الكوينز',
    'balance' => 'الرصيد الحالي',
    'total_coins' => 'إجمالي الكوينز',
    'used_coins' => 'المستخدمة',
    'coins_per_order' => 'لكل طلب',
    'purchase' => 'شراء كوينز',
    'insufficient_balance' => 'رصيد الكوينز غير كافي',
    'purchase_success' => 'تم شراء الكوينز بنجاح',
];
```

## 🧪 الاختبار

### اختبار 1: إنشاء متجر جديد
```bash
# يجب أن يحصل المتجر على الكوينز تلقائياً من الخطة
```

### اختبار 2: إنشاء طلب
```bash
# يجب أن يتم خصم الكوينز تلقائياً
# يجب أن يتم إنشاء معاملة في coin_transactions
```

### اختبار 3: نفاد الكوينز
```bash
# يجب منع إنشاء الطلب إذا لم يكن هناك كوينز كافية
```

## 📊 مثال على الاستخدام

### Scenario 1: خطة جديدة مع الكوينز

```php
// في Plan Seeder
Plan::create([
    'name' => 'Premium Coins Plan',
    'price' => 99.99,
    'enable_coins' => true,
    'coins_amount' => 1000,      // 1000 كوينز عند الاشتراك
    'coins_per_order' => 5,      // 5 كوينز لكل طلب
    'max_stores' => 5,
    // ... باقي الحقول
]);
```

### Scenario 2: متجر جديد

عند إنشاء متجر جديد:
1. يتم التحقق من خطة المستخدم
2. إذا كانت الخطة تدعم الكوينز (`enable_coins = true`)
3. يتم إضافة الكوينز تلقائياً (`coins_amount`)
4. يتم إنشاء معاملة credit في `coin_transactions`

### Scenario 3: طلب جديد

عند إنشاء طلب:
1. يتم التحقق من رصيد الكوينز
2. إذا كان الرصيد كافي، يتم خصم `coins_per_order`
3. يتم تحديث `coins_balance` و `used_coins` في `stores`
4. يتم إنشاء معاملة debit في `coin_transactions`
5. يتم حفظ `coins_used` في `orders`

## 🔧 التطوير المستقبلي

### 1. شراء الكوينز
- إضافة صفحة شراء كوينز
- ربطها بنظام الدفع
- إضافة أسعار مختلفة للكوينز

### 2. إشعارات
- إشعار عند نفاد الكوينز
- إشعار عند شراء كوينز
- إشعار عند خصم الكوينز

### 3. تقارير
- تقرير استهلاك الكوينز
- تقرير المعاملات
- رسوم بيانية

### 4. إعدادات متقدمة
- إعادة شحن تلقائي
- خصومات على شراء الكوينز
- برامج ولاء

## ✅ Checklist النهائي

- [x] Migrations
- [x] Models
- [x] Services
- [x] Controllers
- [x] Routes
- [x] تحديث OrderController
- [ ] Frontend Components
- [ ] Permissions
- [ ] Translations
- [ ] Tests
- [ ] Documentation

## 📝 ملاحظات مهمة

1. **الأمان**: تأكد من التحقق من الملكية قبل أي عملية على الكوينز
2. **Transactions**: استخدم DB transactions لضمان سلامة البيانات
3. **Logging**: تم إضافة logging في CoinService لتتبع العمليات
4. **Performance**: يمكن إضافة Caching للرصيد إذا لزم الأمر

## 🆘 استكشاف الأخطاء

### المشكلة: الكوينز لا تُخصم عند إنشاء الطلب
**الحل**: تأكد من:
- تفعيل `enable_coins` في الخطة
- وجود `coins_per_order` في الخطة
- وجود رصيد كافي في المتجر

### المشكلة: المتجر لا يحصل على كوينز عند الإنشاء
**الحل**: تأكد من:
- تفعيل `enable_coins` في الخطة
- وجود `coins_amount` في الخطة
- عدم وجود أخطاء في Logs
