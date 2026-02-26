import React, { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { router, useForm } from '@inertiajs/react';
import {
    Coins,
    ShoppingCart,
    ArrowLeft,
    CreditCard,
    CheckCircle2,
    AlertCircle,
    Banknote
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { toast } from '@/components/custom-toast';
import { StripeCoinsPaymentForm } from '@/components/payment/stripe-coins-payment-form';

interface Store {
    id: number;
    name: string;
    coins_balance: number;
}

interface Plan {
    id: number;
    name: string;
    coins_per_order: number;
}

interface PaymentMethod {
    id: string;
    name: string;
    label?: string;
    enabled: boolean;
    description?: string;
    config?: any;
    icon?: string;
}

interface Props {
    store: Store;
    plan: Plan;
    coinsPrice: number; // عدد الكوينز لكل وحدة عملة (مثلاً: 10 كوينز لكل دولار)
    currency: string;
    paymentMethods: PaymentMethod[];
}

export default function CoinsPurchase({ store, plan, coinsPrice, currency, paymentMethods }: Props) {
    const { t } = useTranslation();
    const [isSubmitting, setIsSubmitting] = useState(false);
    const { errors } = useForm<{
        store_id: number;
        amount: number;
        payment_method: string;
        receipt_number?: string | null;
        receipt_notes?: string | null;
    }>({
        store_id: store.id,
        amount: 100,
        payment_method: paymentMethods.length > 0 ? paymentMethods[0].id : 'manual',
    });

    const [selectedAmount, setSelectedAmount] = useState(100);
    const [customAmount, setCustomAmount] = useState('');
    const [paymentMethod, setPaymentMethod] = useState(paymentMethods.length > 0 ? paymentMethods[0].id : 'manual');
    const [showStripeForm, setShowStripeForm] = useState(false);
    const [receiptNumber, setReceiptNumber] = useState('');
    const [receiptNotes, setReceiptNotes] = useState('');

    const predefinedAmounts = [100, 250, 500, 1000, 2500, 5000];

    const handleAmountChange = (amount: number | 'custom') => {
        if (amount === 'custom') {
            setSelectedAmount(0);
        } else {
            setSelectedAmount(amount);
            setCustomAmount('');
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        const finalAmount = selectedAmount === 0 && customAmount
            ? parseInt(customAmount)
            : selectedAmount;

        if (!finalAmount || finalAmount < 1 || isNaN(finalAmount)) {
            toast.error('الرجاء إدخال كمية صحيحة من الكوينز');
            return;
        }

        // إذا كانت طريقة الدفع Stripe، نعرض Stripe form
        if (paymentMethod === 'stripe') {
            const stripeMethod = paymentMethods.find(m => m.id === 'stripe');
            if (!stripeMethod?.config?.key) {
                toast.error('Stripe غير مُكوَّن. يرجى التحقق من الإعدادات.');
                return;
            }
            setShowStripeForm(true);
            return;
        }

        // إرسال البيانات مباشرة باستخدام router.post بدلاً من useForm.post
        // لضمان إرسال القيمة الصحيحة
        router.post(route('coins.purchase.store'), {
            store_id: store.id,
            amount: finalAmount,
            payment_method: paymentMethod,
            receipt_number: paymentMethod === 'bank' ? (receiptNumber || null) : null,
            receipt_notes: paymentMethod === 'bank' ? (receiptNotes || null) : null,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                if (paymentMethod === 'bank') {
                    toast.success('تم إرسال طلب شراء الكوينز بنجاح! سيتم إضافتها بعد موافقة الادمن.');
                } else {
                    toast.success(`تم شراء ${finalAmount} كوينز بنجاح!`);
                }
                router.visit(route('coins.index'));
            },
            onError: (errors: any) => {
                const errorMessage = errors.error || Object.values(errors).join(', ') || 'فشل في شراء الكوينز';
                toast.error(errorMessage);
            }
        });
    };

    const finalAmount = selectedAmount === 0 && customAmount
        ? parseInt(customAmount) || 0
        : selectedAmount;

    return (
        <PageTemplate
            title="شراء كوينز"
            description="شراء كوينز إضافية للمتجر"
            url="/coins/purchase"
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'إدارة الكوينز', href: '/coins' },
                { title: 'شراء كوينز' }
            ]}
        >
            <div className="max-w-2xl mx-auto space-y-6">
                {/* Current Balance Card */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Coins className="h-5 w-5 text-blue-600" />
                            الرصيد الحالي
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="text-3xl font-bold text-blue-600 mb-2">
                            {store.coins_balance.toLocaleString()}
                        </div>
                        <p className="text-sm text-muted-foreground">
                            المتجر: {store.name} | الكوينز لكل طلب: {plan.coins_per_order}
                        </p>
                    </CardContent>
                </Card>

                {/* Purchase Form */}
                <Card>
                    <CardHeader>
                        <CardTitle>اختر كمية الكوينز</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSubmit} className="space-y-6">
                            {/* Predefined Amounts */}
                            <div>
                                <Label className="mb-3 block">كميات جاهزة</Label>
                                <div className="grid grid-cols-3 gap-3">
                                    {predefinedAmounts.map((amount) => (
                                        <button
                                            key={amount}
                                            type="button"
                                            onClick={() => handleAmountChange(amount)}
                                            className={`p-4 border rounded-lg text-center transition-all ${selectedAmount === amount
                                                ? 'border-primary bg-primary/10 text-primary font-semibold'
                                                : 'border-gray-200 hover:border-primary/50'
                                                }`}
                                        >
                                            <div className="text-lg font-bold">{amount}</div>
                                            <div className="text-xs text-muted-foreground">كوينز</div>
                                        </button>
                                    ))}
                                    <button
                                        type="button"
                                        onClick={() => handleAmountChange('custom')}
                                        className={`p-4 border rounded-lg text-center transition-all ${selectedAmount === 0
                                            ? 'border-primary bg-primary/10 text-primary font-semibold'
                                            : 'border-gray-200 hover:border-primary/50'
                                            }`}
                                    >
                                        <div className="text-lg font-bold">مخصص</div>
                                        <div className="text-xs text-muted-foreground">أدخل الكمية</div>
                                    </button>
                                </div>
                            </div>

                            {/* Custom Amount Input */}
                            {selectedAmount === 0 && (
                                <div>
                                    <Label htmlFor="custom_amount">الكمية المخصصة</Label>
                                    <Input
                                        id="custom_amount"
                                        type="number"
                                        min="1"
                                        value={customAmount}
                                        onChange={(e) => setCustomAmount(e.target.value)}
                                        placeholder="أدخل كمية الكوينز"
                                        className="mt-1"
                                    />
                                    {errors.amount && (
                                        <p className="text-sm text-red-600 mt-1">{errors.amount}</p>
                                    )}
                                </div>
                            )}

                            {/* Payment Method */}
                            <div>
                                <Label className="mb-3 block">طريقة الدفع</Label>
                                <RadioGroup value={paymentMethod} onValueChange={setPaymentMethod}>
                                    <div className="space-y-2">
                                        {paymentMethods.map((method) => {
                                            const IconComponent = method.icon === 'Banknote' ? Banknote : CreditCard;

                                            return (
                                                <div key={method.id} className="flex items-center space-x-2 space-x-reverse p-4 border rounded-lg hover:border-primary/50 transition-colors">
                                                    <RadioGroupItem value={method.id} id={method.id} />
                                                    <Label htmlFor={method.id} className="flex-1 cursor-pointer">
                                                        <div className="flex items-center gap-2">
                                                            <IconComponent className="h-4 w-4" />
                                                            <span>{method.label || method.name}</span>
                                                        </div>
                                                        {method.description && (
                                                            <p className="text-xs text-muted-foreground mt-1">
                                                                {method.description}
                                                            </p>
                                                        )}
                                                    </Label>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </RadioGroup>
                                <input type="hidden" name="payment_method" value={paymentMethod} />
                                {errors.payment_method && (
                                    <p className="text-sm text-red-600 mt-1">{errors.payment_method}</p>
                                )}
                            </div>

                            {/* Receipt Information for Bank Transfer */}
                            {paymentMethod === 'bank' && (
                                <div className="space-y-4 p-4 border rounded-lg bg-yellow-50 border-yellow-200">
                                    <div className="flex items-center gap-2 mb-2">
                                        <Banknote className="h-4 w-4 text-yellow-600" />
                                        <Label className="font-semibold text-yellow-900">معلومات التحويل البنكي</Label>
                                    </div>
                                    <div>
                                        <Label htmlFor="receipt_number">رقم الإيصال (اختياري)</Label>
                                        <Input
                                            id="receipt_number"
                                            type="text"
                                            value={receiptNumber}
                                            onChange={(e) => setReceiptNumber(e.target.value)}
                                            placeholder="أدخل رقم إيصال التحويل إن وجد"
                                            className="mt-1"
                                        />
                                        <p className="text-xs text-muted-foreground mt-1">
                                            رقم الإيصال من التحويل البنكي (إن وجد)
                                        </p>
                                    </div>
                                    <div>
                                        <Label htmlFor="receipt_notes">ملاحظات إضافية (اختياري)</Label>
                                        <Textarea
                                            id="receipt_notes"
                                            value={receiptNotes}
                                            onChange={(e) => setReceiptNotes(e.target.value)}
                                            placeholder="أدخل أي ملاحظات إضافية عن عملية التحويل..."
                                            className="mt-1"
                                            rows={3}
                                        />
                                        <p className="text-xs text-muted-foreground mt-1">
                                            سيتم مراجعة الطلب من قبل الادمن قبل إضافة الكوينز إلى حسابك
                                        </p>
                                    </div>
                                </div>
                            )}

                            {/* Summary */}
                            {finalAmount > 0 && (
                                <Card className="bg-blue-50 border-blue-200">
                                    <CardContent className="pt-6">
                                        <div className="space-y-2">
                                            <div className="flex items-center justify-between">
                                                <span className="text-muted-foreground">الكمية المطلوبة:</span>
                                                <span className="font-semibold">{finalAmount.toLocaleString()} كوينز</span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span className="text-muted-foreground">السعر:</span>
                                                <span className="font-semibold">
                                                    {((finalAmount / coinsPrice)).toFixed(2)} {currency}
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span className="text-muted-foreground">الرصيد بعد الشراء:</span>
                                                <span className="font-bold text-blue-600">
                                                    {(store.coins_balance + finalAmount).toLocaleString()} كوينز
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between pt-2 border-t">
                                                <span className="text-muted-foreground">عدد الطلبات المتوقعة:</span>
                                                <span className="font-semibold text-green-600">
                                                    {Math.floor((store.coins_balance + finalAmount) / plan.coins_per_order)} طلب
                                                </span>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            )}

                            {/* Actions */}
                            {!showStripeForm && (
                                <div className="flex items-center gap-4">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => router.visit(route('coins.index'))}
                                    >
                                        <ArrowLeft className="h-4 w-4 mr-2" />
                                        إلغاء
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={isSubmitting || finalAmount < 1}
                                        className="flex-1"
                                    >
                                        <ShoppingCart className="h-4 w-4 mr-2" />
                                        {isSubmitting ? 'جاري المعالجة...' : 'شراء الكوينز'}
                                    </Button>
                                </div>
                            )}
                        </form>

                        {/* Stripe Payment Form */}
                        {showStripeForm && paymentMethod === 'stripe' && (
                            <div className="mt-6 p-6 border rounded-lg bg-white">
                                <div className="flex items-center justify-between mb-4">
                                    <h3 className="text-lg font-semibold">دفع عبر Stripe</h3>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => setShowStripeForm(false)}
                                    >
                                        <ArrowLeft className="h-4 w-4 mr-2" />
                                        العودة
                                    </Button>
                                </div>
                                {(() => {
                                    const stripeMethod = paymentMethods.find(m => m.id === 'stripe');
                                    if (!stripeMethod?.config?.key) {
                                        return (
                                            <div className="p-4 text-center text-red-500 border border-red-200 rounded-lg bg-red-50">
                                                Stripe غير مُكوَّن. يرجى التحقق من الإعدادات.
                                            </div>
                                        );
                                    }
                                    return (
                                        <StripeCoinsPaymentForm
                                            storeId={store.id}
                                            coinsAmount={finalAmount}
                                            amount={finalAmount / coinsPrice}
                                            currency={currency}
                                            stripeKey={stripeMethod.config.key}
                                            onSuccess={() => {
                                                setShowStripeForm(false);
                                                router.visit(route('coins.index'));
                                            }}
                                            onCancel={() => setShowStripeForm(false)}
                                        />
                                    );
                                })()}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Info Card */}
                <Card className="bg-blue-50 border-blue-200">
                    <CardContent className="pt-6">
                        <div className="flex items-start gap-3">
                            <CheckCircle2 className="h-5 w-5 text-blue-600 mt-0.5" />
                            <div className="flex-1">
                                <h4 className="font-semibold text-blue-900 mb-1">معلومات السعر</h4>
                                <p className="text-sm text-blue-800">
                                    سعر الكوينز: {coinsPrice} كوينز لكل {currency === 'USD' ? 'دولار' : currency}
                                </p>
                                <p className="text-xs text-blue-700 mt-1">
                                    يمكنك اختيار طريقة الدفع المناسبة من القائمة أعلاه
                                </p>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </PageTemplate>
    );
}
