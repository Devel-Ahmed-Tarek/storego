# نظرة شاملة على مشروع StoreGo SaaS

## 📋 نظرة عامة

**StoreGo SaaS** هو منصة SaaS متعددة المتاجر للتجارة الإلكترونية مبنية على Laravel و React. تسمح للمستخدمين بإنشاء وإدارة متاجر إلكترونية متعددة من لوحة تحكم واحدة.

---

## 🏗️ البنية المعمارية

### التقنيات المستخدمة

#### Backend:
- **Laravel 12** - إطار عمل PHP
- **PHP 8.2+**
- **MySQL/MariaDB** - قاعدة البيانات
- **Inertia.js** - للربط بين Laravel و React
- **Spatie Permission** - إدارة الصلاحيات والأدوار

#### Frontend:
- **React 19** - مكتبة JavaScript
- **TypeScript** - للكتابة الآمنة
- **Tailwind CSS 4** - إطار CSS
- **Radix UI** - مكونات UI
- **Vite** - أداة البناء

#### الميزات الإضافية:
- **PWA Support** - دعم التطبيقات التقدمية
- **Multi-language** - دعم متعدد اللغات (i18next)
- **Payment Gateways** - 30+ بوابة دفع
- **Media Library** - إدارة الملفات والصور

---

## 💼 نموذج العمل (Business Model)

### 1. نموذج SaaS متعدد المستأجرين (Multi-Tenant SaaS)

المشروع يعمل كنظام SaaS حيث:
- **المستخدمون الرئيسيون (Companies)**: يدفعون اشتراك شهري/سنوي للحصول على خطة
- **كل شركة** يمكنها إنشاء وإدارة متاجر متعددة حسب خطتها
- **كل متجر** له عنوان URL خاص به (`/store/{slug}`)
- **دعم النطاقات المخصصة** لكل متجر

### 2. نظام الخطط (Plans System)

#### أنواع الخطط:
- **Free Plan** (الخطة المجانية): خطة افتراضية مع قيود
- **Paid Plans** (الخطط المدفوعة): خطط مختلفة بأسعار وميزات متنوعة
- **Trial Plans** (خطط التجربة): فترة تجريبية مجانية

#### ميزات الخطط:
- عدد المتاجر المسموح بها (`max_stores`)
- عدد المستخدمين لكل متجر (`max_users_per_store`)
- عدد المنتجات لكل متجر (`max_products_per_store`)
- القوالب المتاحة (`themes`)
- النطاقات المخصصة (`enable_custdomain`)
- النطاقات الفرعية (`enable_custsubdomain`)
- إزالة العلامة التجارية (`enable_branding`)
- دعم PWA (`pwa_business`)
- دعم ChatGPT (`enable_chatgpt`)
- الصفحات المخصصة (`enable_custom_pages`)
- نظام المدونة (`enable_blog`)
- طرق الشحن (`enable_shipping_method`)
- حد التخزين (`storage_limit`)

### 3. نظام الإيرادات

#### مصادر الدخل:
1. **اشتراكات الخطط**: دفع شهري/سنوي للخطط
2. **نظام الإحالة (Referral System)**: عمولات للمستخدمين الذين يجلبون عملاء جدد
3. **الرسوم الإضافية**: رسوم على الميزات الإضافية

---

## 🗂️ هيكل المشروع

### المجلدات الرئيسية:

```
app/
├── Console/          # أوامر Artisan
├── Events/           # الأحداث
├── Http/
│   ├── Controllers/  # 139+ Controller
│   ├── Middleware/   # Middleware مخصص
│   └── Requests/     # Form Requests
├── Libraries/        # مكتبات مخصصة
├── Models/           # 55+ Model
├── Services/         # خدمات الأعمال
├── Observers/        # Model Observers
└── Policies/         # Authorization Policies

resources/
├── js/               # 679+ ملف React/TypeScript
│   ├── Components/   # مكونات React
│   ├── Pages/        # صفحات Inertia
│   └── Layouts/      # التخطيطات
├── css/              # ملفات CSS
└── lang/             # ملفات الترجمة

database/
├── migrations/       # 61+ Migration
└── seeders/          # 35+ Seeder

routes/
├── web.php           # Routes الرئيسية
├── auth.php          # Routes المصادقة
└── settings.php      # Routes الإعدادات
```

---

## 📊 النماذج الأساسية (Core Models)

### 1. User (المستخدم)
- **أنواع المستخدمين**:
  - `superadmin`: المشرف الرئيسي
  - `admin`: المشرف
  - `company`: الشركة/المستأجر
- **العلاقات**:
  - `plan`: الخطة المشترك بها
  - `stores`: المتاجر المملوكة
  - `referrals`: الإحالات
  - `payoutRequests`: طلبات السحب

### 2. Store (المتجر)
- **المعلومات الأساسية**:
  - `name`, `slug`, `description`
  - `theme`: القالب المستخدم
  - `user_id`: المالك
- **النطاقات**:
  - `custom_domain`: نطاق مخصص
  - `custom_subdomain`: نطاق فرعي
- **PWA Settings**:
  - `enable_pwa`, `pwa_name`, `pwa_icon`, إلخ
- **العلاقات**:
  - `products`: المنتجات
  - `categories`: الفئات
  - `orders`: الطلبات
  - `blogs`: المدونات

### 3. Plan (الخطة)
- **المعلومات**:
  - `name`, `price`, `yearly_price`
  - `duration`: مدة الاشتراك
  - `max_stores`, `max_users_per_store`, `max_products_per_store`
  - `themes`: القوالب المتاحة
  - `module`: الميزات المتاحة

### 4. Product (المنتج)
- **المعلومات**:
  - `name`, `sku`, `description`
  - `price`, `sale_price`, `stock`
  - `variants`: المتغيرات (الأحجام، الألوان، إلخ)
  - `custom_fields`: حقول مخصصة
  - `images`: الصور

### 5. Order (الطلب)
- **المعلومات**:
  - `order_number`: رقم الطلب
  - `status`: حالة الطلب
  - `payment_status`: حالة الدفع
  - `subtotal`, `tax_amount`, `shipping_amount`, `total_amount`
  - `payment_method`, `payment_gateway`
  - `shipping_address`, `billing_address`

### 6. Category (الفئة)
- تنظيم المنتجات في فئات

### 7. Customer (العميل)
- عملاء المتاجر
- `addresses`: عناوين الشحن

### 8. Blog (المدونة)
- نظام مدونة لكل متجر
- `categories`, `tags`, `comments`

---

## 🔐 نظام الصلاحيات

### الأدوار (Roles):
- **Super Admin**: صلاحيات كاملة
- **Admin**: إدارة محدودة
- **Store Manager**: إدارة المتجر
- **Customer**: عميل عادي

### الصلاحيات (Permissions):
- `manage-stores`, `view-stores`, `create-stores`, `edit-stores`, `delete-stores`
- `manage-products`, `view-products`, `create-products`, `edit-products`, `delete-products`
- `manage-orders`, `view-orders`, `edit-orders`, `delete-orders`
- `manage-customers`, `view-customers`, `create-customers`, `edit-customers`
- `manage-blog`, `view-blog`, `create-blog`, `edit-blog`, `delete-blog`
- `manage-plans`, `view-plans`, `subscribe-plans`
- `manage-permissions`, `manage-roles`, `manage-users`
- وغيرها الكثير...

---

## 💳 بوابات الدفع المدعومة

المشروع يدعم **30+ بوابة دفع**:

1. **Stripe** - دفع عالمي
2. **PayPal** - دفع عالمي
3. **Razorpay** - الهند
4. **MercadoPago** - أمريكا اللاتينية
5. **Paystack** - أفريقيا
6. **Flutterwave** - أفريقيا
7. **PayTabs** - الشرق الأوسط
8. **Skrill** - دفع عالمي
9. **CoinGate** - العملات المشفرة
10. **PayFast** - جنوب أفريقيا
11. **Mollie** - أوروبا
12. **ToyyibPay** - ماليزيا
13. **Iyzipay** - تركيا
14. **Benefit** - البحرين
15. **Ozow** - جنوب أفريقيا
16. **Easebuzz** - الهند
17. **Khalti** - نيبال
18. **Authorize.Net** - أمريكا
19. **FedaPay** - أفريقيا
20. **PayHere** - سريلانكا
21. **CinetPay** - أفريقيا
22. **Paiement** - أفريقيا
23. **Nepalste** - نيبال
24. **YooKassa** - روسيا
25. **Aamarpay** - بنغلاديش
26. **Midtrans** - إندونيسيا
27. **PaymentWall** - دفع عالمي
28. **SSPay** - دفع عالمي
29. **PayTR** - تركيا
30. **Tap** - الشرق الأوسط
31. **Xendit** - جنوب شرق آسيا
32. **Bank Transfer** - التحويل البنكي

---

## 🎨 القوالب المتاحة (Themes)

المشروع يدعم **10+ قوالب** جاهزة:

1. **Home & Accessories** (افتراضي)
2. **Fashion & Apparel** - الأزياء
3. **Electronics & Technology** - الإلكترونيات
4. **Beauty & Cosmetics** - التجميل
5. **Jewelry & Accessories** - المجوهرات
6. **Watches & Timepieces** - الساعات
7. **Furniture & Interior** - الأثاث
8. **Cars & Automotive** - السيارات
9. **Baby & Kids** - الأطفال
10. **Perfume & Fragrances** - العطور

---

## 🚀 الميزات الرئيسية

### 1. إدارة المتاجر
- إنشاء متاجر متعددة
- إعدادات مخصصة لكل متجر
- دعم النطاقات المخصصة
- PWA لكل متجر

### 2. إدارة المنتجات
- منتجات بسيطة ومتغيرة
- إدارة المخزون
- الصور المتعددة
- الحقول المخصصة
- التصنيفات والعلامات

### 3. إدارة الطلبات
- معالجة الطلبات
- تتبع الشحن
- إدارة الدفع
- الفواتير

### 4. إدارة العملاء
- قاعدة بيانات العملاء
- عناوين الشحن
- سجل الطلبات

### 5. نظام المدونة
- مقالات المدونة
- الفئات والعلامات
- التعليقات

### 6. نظام الكوبونات
- كوبونات المتجر
- كوبونات النظام (للخطط)

### 7. نظام الشحن
- طرق شحن متعددة
- حساب تكاليف الشحن

### 8. نظام الضرائب
- إدارة الضرائب
- حساب الضرائب تلقائياً

### 9. نظام المراجعات
- مراجعات المنتجات
- التقييمات
- ردود المتجر

### 10. نظام الإحالة
- رموز الإحالة
- تتبع الإحالات
- طلبات السحب

### 11. نظام POS
- نقطة البيع
- المعاملات
- الإيصالات

### 12. Express Checkout
- دفع سريع
- روابط الدفع

### 13. Webhooks
- Webhooks مخصصة
- تكامل مع أنظمة خارجية

### 14. AI Templates
- قوالب مدعومة بالذكاء الاصطناعي
- تكامل ChatGPT

### 15. Email Templates
- قوالب البريد الإلكتروني
- تخصيص الرسائل

### 16. Analytics & Reporting
- إحصائيات المبيعات
- تقارير الأداء
- تصدير البيانات

---

## 🔄 تدفق العمل (Workflow)

### 1. تسجيل المستخدم الجديد:
```
1. المستخدم يسجل حساب جديد (type: company)
2. يتم تعيين خطة افتراضية (Free Plan)
3. يتم إنشاء متجر افتراضي تلقائياً
4. يتم نسخ الإعدادات من Super Admin
5. المستخدم يمكنه البدء في إدارة متجره
```

### 2. عملية الشراء:
```
1. العميل يتصفح المتجر
2. يضيف منتجات للسلة
3. يطبق كوبون (إن وجد)
4. يملأ بيانات الشحن
5. يختار طريقة الدفع
6. يتم إنشاء الطلب
7. يتم معالجة الدفع
8. يتم تحديث المخزون
9. يتم إرسال إشعارات
```

### 3. عملية الاشتراك في خطة:
```
1. المستخدم يختار خطة
2. يملأ بيانات الدفع
3. يتم معالجة الدفع عبر بوابة الدفع
4. يتم تفعيل الخطة
5. يتم تحديث حدود المستخدم
```

---

## 📁 الملفات المهمة

### Controllers الرئيسية:
- `StoreController` - إدارة المتاجر
- `ProductController` - إدارة المنتجات
- `OrderController` - إدارة الطلبات
- `PlanController` - إدارة الخطط
- `DashboardController` - لوحة التحكم
- `ThemeController` - عرض المتاجر (Frontend)

### Services:
- `OrderService` - منطق معالجة الطلبات
- `CartCalculationService` - حساب السلة
- `EmailTemplateService` - قوالب البريد
- `WebhookService` - معالجة Webhooks
- `WhatsAppService` - تكامل WhatsApp

### Middleware:
- `CheckPlanAccess` - التحقق من صلاحيات الخطة
- `SuperAdminMiddleware` - صلاحيات Super Admin
- `StoreStatusMiddleware` - حالة المتجر

---

## 🌐 البنية التقنية

### Frontend Architecture:
- **Inertia.js**: ربط Laravel مع React بدون API
- **React Components**: مكونات قابلة لإعادة الاستخدام
- **TypeScript**: للكتابة الآمنة
- **Tailwind CSS**: للتصميم
- **Radix UI**: مكونات UI متقدمة

### Backend Architecture:
- **MVC Pattern**: Model-View-Controller
- **Service Layer**: منطق الأعمال في Services
- **Repository Pattern**: (جزئياً)
- **Event-Driven**: استخدام Events و Listeners
- **Queue System**: للمهام الخلفية

### Database:
- **MySQL/MariaDB**: قاعدة البيانات الرئيسية
- **Relationships**: علاقات Eloquent
- **Migrations**: إدارة قاعدة البيانات
- **Seeders**: بيانات أولية

---

## 🔒 الأمان

- **Authentication**: Laravel Sanctum
- **Authorization**: Spatie Permission
- **CSRF Protection**: حماية Laravel
- **XSS Protection**: تنظيف المدخلات
- **SQL Injection**: Eloquent ORM
- **2FA**: Google 2FA
- **Impersonation**: Super Admin يمكنه انتحال هوية المستخدمين

---

## 📈 قابلية التوسع

- **Multi-tenant**: دعم مستأجرين متعددين
- **Queue System**: للمهام الثقيلة
- **Caching**: نظام التخزين المؤقت
- **CDN Ready**: جاهز لاستخدام CDN
- **Load Balancing**: قابل للتوازن

---

## 🎯 حالات الاستخدام

1. **شركة تريد بيع منتجات متعددة**: يمكن إنشاء متاجر منفصلة لكل فئة
2. **وكالة تسويق**: إدارة متاجر متعددة للعملاء
3. **متجر إلكتروني بسيط**: متجر واحد بخطة مجانية
4. **منصة تجارة إلكترونية**: متاجر متعددة بخطة مدفوعة

---

## 📝 الخلاصة

**StoreGo SaaS** هو منصة SaaS متكاملة للتجارة الإلكترونية تتيح:
- إنشاء وإدارة متاجر متعددة
- نظام اشتراكات مرن
- دعم 30+ بوابة دفع
- 10+ قوالب جاهزة
- نظام صلاحيات متقدم
- ميزات متقدمة (PWA, Blog, POS, إلخ)

المشروع مبني على أحدث التقنيات ويتبع أفضل الممارسات في تطوير Laravel و React.
