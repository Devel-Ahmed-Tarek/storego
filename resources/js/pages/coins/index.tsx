import React, { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { router, usePage } from '@inertiajs/react';
import {
    Coins,
    TrendingUp,
    TrendingDown,
    ShoppingCart,
    Plus,
    ArrowUpRight,
    ArrowDownRight,
    Calendar,
    FileText,
    RefreshCw,
    Clock,
    CheckCircle,
    XCircle,
    AlertCircle,
    DollarSign
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { format } from 'date-fns';
import { ar } from 'date-fns/locale';

interface Store {
    id: number;
    name: string;
    coins_balance: number;
    total_coins: number;
    used_coins: number;
    held_coins?: number;
}

interface Plan {
    id: number;
    name: string;
    coins_per_order: number;
    enable_coins: boolean;
}

interface CoinTransaction {
    id: number;
    coins_amount: number;
    type: 'credit' | 'debit';
    description: string;
    created_at: string;
    order?: {
        id: number;
        order_number: string;
    } | null;
}

interface Statistics {
    balance: number;
    total_coins: number;
    used_coins: number;
    total_credits: number;
    total_debits: number;
    transactions_count: number;
}

interface CoinPurchase {
    id: number;
    coins_amount: number;
    amount: number;
    currency: string;
    payment_method: string;
    status: 'pending' | 'completed' | 'failed' | 'cancelled';
    receipt_number?: string | null;
    receipt_notes?: string | null;
    rejection_reason?: string | null;
    created_at: string;
    approved_at?: string | null;
    rejected_at?: string | null;
}

interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
}

interface Props {
    store: Store;
    plan: Plan;
    statistics: Statistics;
    transactions: PaginatedData<CoinTransaction>;
    coinPurchases?: PaginatedData<CoinPurchase>;
    filters?: {
        transactions_page?: number;
        transactions_per_page?: number;
        purchases_page?: number;
        purchases_per_page?: number;
    };
}

export default function CoinsIndex({ store, plan, statistics, transactions, coinPurchases, heldCoins = [], filters = {} }: Props) {
    const { t } = useTranslation();
    const [loading, setLoading] = useState(false);

    const handleRefresh = () => {
        setLoading(true);
        router.reload({
            onFinish: () => setLoading(false)
        });
    };

    const handlePurchase = () => {
        router.visit(route('coins.purchase'));
    };

    // حساب النسبة المئوية للاستهلاك
    const usagePercentage = statistics.total_coins > 0
        ? (statistics.used_coins / statistics.total_coins) * 100
        : 0;

    // حساب عدد الطلبات المتبقية (بناءً على الرصيد المتاح)
    const availableBalance = statistics.available_balance ?? statistics.balance;
    const remainingOrders = plan.coins_per_order > 0
        ? Math.floor(availableBalance / plan.coins_per_order)
        : 0;

    return (
        <PageTemplate
            title="إدارة الكوينز"
            description="عرض وإدارة استهلاك الكوينز للمتجر"
            url="/coins"
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'إدارة الكوينز' }
            ]}
        >
            <div className="space-y-6">
                {/* Header with refresh button */}
                <div className="flex items-center justify-between">
                    <div>
                        <h2 className="text-2xl font-bold">إدارة الكوينز - {store.name}</h2>
                        <p className="text-muted-foreground mt-1">
                            خطة: {plan.name} | {plan.coins_per_order} كوينز لكل طلب
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handleRefresh}
                            disabled={loading}
                        >
                            <RefreshCw className={`h-4 w-4 mr-2 ${loading ? 'animate-spin' : ''}`} />
                            تحديث
                        </Button>
                        <Button onClick={handlePurchase}>
                            <Plus className="h-4 w-4 mr-2" />
                            شراء كوينز
                        </Button>
                    </div>
                </div>

                {/* Statistics Cards */}
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                    {/* الرصيد الحالي */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">الرصيد الحالي</CardTitle>
                            <Coins className="h-4 w-4 text-blue-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-blue-600">{statistics.balance}</div>
                            <p className="text-xs text-muted-foreground mt-1">
                                {remainingOrders} طلب متبقي
                            </p>
                        </CardContent>
                    </Card>

                    {/* الرصيد المتاح */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">الرصيد المتاح</CardTitle>
                            <CheckCircle className="h-4 w-4 text-green-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-green-600">{availableBalance}</div>
                            <p className="text-xs text-muted-foreground mt-1">
                                {statistics.held_coins ? `${statistics.held_coins} معلقة` : 'كلها متاحة'}
                            </p>
                        </CardContent>
                    </Card>

                    {/* الكوينز المعلقة */}
                    {statistics.held_coins && statistics.held_coins > 0 && (
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle className="text-sm font-medium">معلقة</CardTitle>
                                <Clock className="h-4 w-4 text-orange-600" />
                            </CardHeader>
                            <CardContent>
                                <div className="text-3xl font-bold text-orange-600">{statistics.held_coins}</div>
                                <p className="text-xs text-muted-foreground mt-1">
                                    في طلبات الدروب شيبنج
                                </p>
                            </CardContent>
                        </Card>
                    )}

                    {/* إجمالي الكوينز */}
                    <Card className={statistics.held_coins && statistics.held_coins > 0 ? '' : 'md:col-span-2'}>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">إجمالي الكوينز</CardTitle>
                            <TrendingUp className="h-4 w-4 text-green-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-green-600">{statistics.total_coins}</div>
                            <p className="text-xs text-muted-foreground mt-1">
                                الكوينز المستلمة
                            </p>
                        </CardContent>
                    </Card>

                    {/* المستخدمة */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">المستخدمة</CardTitle>
                            <TrendingDown className="h-4 w-4 text-red-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-red-600">{statistics.used_coins}</div>
                            <p className="text-xs text-muted-foreground mt-1">
                                {usagePercentage.toFixed(1)}% من الإجمالي
                            </p>
                        </CardContent>
                    </Card>

                    {/* لكل طلب */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                            <CardTitle className="text-sm font-medium">لكل طلب</CardTitle>
                            <ShoppingCart className="h-4 w-4 text-purple-600" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-3xl font-bold text-purple-600">{plan.coins_per_order}</div>
                            <p className="text-xs text-muted-foreground mt-1">
                                كوينز مطلوبة
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Progress Bar */}
                <Card>
                    <CardHeader>
                        <CardTitle>مستوى الاستهلاك</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="space-y-2">
                            <div className="flex items-center justify-between text-sm">
                                <span className="text-muted-foreground">الاستهلاك</span>
                                <span className="font-medium">{usagePercentage.toFixed(1)}%</span>
                            </div>
                            <div className="w-full bg-gray-200 rounded-full h-3">
                                <div
                                    className={`h-3 rounded-full transition-all ${usagePercentage < 50 ? 'bg-green-500' :
                                        usagePercentage < 80 ? 'bg-yellow-500' : 'bg-red-500'
                                        }`}
                                    style={{ width: `${Math.min(usagePercentage, 100)}%` }}
                                />
                            </div>
                            <div className="flex items-center justify-between text-xs text-muted-foreground">
                                <span>0</span>
                                <span>{statistics.total_coins}</span>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Coin Purchase Requests */}
                {coinPurchases && coinPurchases.data && coinPurchases.data.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ShoppingCart className="h-5 w-5" />
                                طلبات شراء الكوينز
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">التاريخ</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">الكمية</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">المبلغ</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">طريقة الدفع</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">الحالة</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">ملاحظات</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {coinPurchases.data.map((purchase) => {
                                            const getStatusBadge = () => {
                                                switch (purchase.status) {
                                                    case 'pending':
                                                        return (
                                                            <Badge variant="outline" className="bg-yellow-50 text-yellow-800 border-yellow-200">
                                                                <Clock className="h-3 w-3 mr-1" />
                                                                قيد الانتظار
                                                            </Badge>
                                                        );
                                                    case 'completed':
                                                        return (
                                                            <Badge variant="outline" className="bg-green-50 text-green-800 border-green-200">
                                                                <CheckCircle className="h-3 w-3 mr-1" />
                                                                مكتمل
                                                            </Badge>
                                                        );
                                                    case 'cancelled':
                                                        return (
                                                            <Badge variant="outline" className="bg-red-50 text-red-800 border-red-200">
                                                                <XCircle className="h-3 w-3 mr-1" />
                                                                ملغي
                                                            </Badge>
                                                        );
                                                    case 'failed':
                                                        return (
                                                            <Badge variant="outline" className="bg-gray-50 text-gray-800 border-gray-200">
                                                                <AlertCircle className="h-3 w-3 mr-1" />
                                                                فاشل
                                                            </Badge>
                                                        );
                                                    default:
                                                        return <Badge>{purchase.status}</Badge>;
                                                }
                                            };

                                            return (
                                                <tr key={purchase.id} className="border-b hover:bg-gray-50">
                                                    <td className="py-3 px-4 text-sm">
                                                        <div className="flex items-center gap-2">
                                                            <Calendar className="h-4 w-4 text-muted-foreground" />
                                                            {format(new Date(purchase.created_at), 'yyyy-MM-dd HH:mm', { locale: ar })}
                                                        </div>
                                                        {purchase.approved_at && (
                                                            <div className="text-xs text-green-600 mt-1">
                                                                تمت الموافقة: {format(new Date(purchase.approved_at), 'yyyy-MM-dd HH:mm', { locale: ar })}
                                                            </div>
                                                        )}
                                                        {purchase.rejected_at && (
                                                            <div className="text-xs text-red-600 mt-1">
                                                                تم الرفض: {format(new Date(purchase.rejected_at), 'yyyy-MM-dd HH:mm', { locale: ar })}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        <div className="flex items-center gap-1">
                                                            <Coins className="h-4 w-4 text-yellow-500" />
                                                            <span className="font-semibold">{purchase.coins_amount}</span>
                                                        </div>
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        <div className="flex items-center gap-1">
                                                            <DollarSign className="h-4 w-4 text-green-500" />
                                                            <span className="font-medium">{purchase.amount} {purchase.currency}</span>
                                                        </div>
                                                    </td>
                                                    <td className="py-3 px-4 text-sm text-muted-foreground">
                                                        {purchase.payment_method === 'bank' ? 'تحويل بنكي' :
                                                            purchase.payment_method === 'stripe' ? 'Stripe' :
                                                                purchase.payment_method}
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        {getStatusBadge()}
                                                    </td>
                                                    <td className="py-3 px-4 text-sm text-muted-foreground max-w-xs">
                                                        <div className="space-y-1">
                                                            {purchase.receipt_number && (
                                                                <div>
                                                                    <span className="font-medium">رقم الإيصال: </span>
                                                                    <span>{purchase.receipt_number}</span>
                                                                </div>
                                                            )}
                                                            {purchase.receipt_notes && (
                                                                <div className="text-xs truncate" title={purchase.receipt_notes}>
                                                                    {purchase.receipt_notes}
                                                                </div>
                                                            )}
                                                            {purchase.rejection_reason && (
                                                                <div className="text-xs text-red-600 truncate" title={purchase.rejection_reason}>
                                                                    <span className="font-medium">سبب الرفض: </span>
                                                                    {purchase.rejection_reason}
                                                                </div>
                                                            )}
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination for Coin Purchases */}
                            {coinPurchases.links && coinPurchases.links.length > 3 && (
                                <div className="mt-4 pt-4 border-t flex items-center justify-between">
                                    <div className="text-sm text-muted-foreground">
                                        {t('Showing')} <span className="font-medium">{coinPurchases.from || 0}</span> {t('to')} <span className="font-medium">{coinPurchases.to || 0}</span> {t('of')} <span className="font-medium">{coinPurchases.total || 0}</span> {t('purchase requests')}
                                    </div>
                                    <div className="flex gap-1">
                                        {coinPurchases.links.map((link: any, i: number) => {
                                            const isTextLink = link.label === "&laquo; Previous" || link.label === "Next &raquo;" || link.label.includes('Previous') || link.label.includes('Next');
                                            const label = link.label.replace("&laquo; ", "").replace(" &raquo;", "");

                                            return (
                                                <Button
                                                    key={`purchases-pagination-${i}`}
                                                    variant={link.active ? 'default' : 'outline'}
                                                    size={isTextLink ? "sm" : "icon"}
                                                    className={isTextLink ? "px-3" : "h-8 w-8"}
                                                    disabled={!link.url}
                                                    onClick={() => link.url && router.get(link.url, {}, { preserveState: true, preserveScroll: true })}
                                                >
                                                    {isTextLink ? label : <span dangerouslySetInnerHTML={{ __html: link.label }} />}
                                                </Button>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Held Coins from Dropshipping */}
                {heldCoins && heldCoins.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Clock className="h-5 w-5 text-orange-600" />
                                الكوينز المعلقة من طلبات الدروب شيبنج
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">التاريخ</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">الكمية</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">النوع</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">المنتج</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">المورد</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">الطلب</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">الحالة</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {heldCoins.map((heldCoin) => (
                                            <tr key={heldCoin.id} className="border-b hover:bg-gray-50">
                                                <td className="py-3 px-4 text-sm">
                                                    <div className="flex items-center gap-2">
                                                        <Calendar className="h-4 w-4 text-muted-foreground" />
                                                        {format(new Date(heldCoin.created_at), 'yyyy-MM-dd HH:mm', { locale: ar })}
                                                    </div>
                                                </td>
                                                <td className="py-3 px-4">
                                                    <div className="flex items-center gap-1">
                                                        <Coins className="h-4 w-4 text-orange-500" />
                                                        <span className="font-semibold">{heldCoin.coins_amount}</span>
                                                    </div>
                                                </td>
                                                <td className="py-3 px-4">
                                                    <Badge variant="outline" className="bg-blue-50 text-blue-800 border-blue-200">
                                                        {heldCoin.type === 'profit' ? 'ربح' : 'عمولة'}
                                                    </Badge>
                                                </td>
                                                <td className="py-3 px-4 text-sm text-muted-foreground">
                                                    {heldCoin.dropshipping_order?.product_name || 'N/A'}
                                                </td>
                                                <td className="py-3 px-4 text-sm text-muted-foreground">
                                                    {heldCoin.dropshipping_order?.supplier_store || 'N/A'}
                                                </td>
                                                <td className="py-3 px-4">
                                                    {heldCoin.order ? (
                                                        <Button
                                                            variant="link"
                                                            size="sm"
                                                            className="h-auto p-0"
                                                            onClick={() => router.get(`/orders/${heldCoin.order?.id}`)}
                                                        >
                                                            #{heldCoin.order.order_number}
                                                        </Button>
                                                    ) : (
                                                        <span className="text-muted-foreground text-sm">-</span>
                                                    )}
                                                </td>
                                                <td className="py-3 px-4">
                                                    <Badge variant="outline" className={
                                                        heldCoin.status === 'held'
                                                            ? 'bg-orange-50 text-orange-800 border-orange-200'
                                                            : 'bg-yellow-50 text-yellow-800 border-yellow-200'
                                                    }>
                                                        {heldCoin.status === 'held' ? (
                                                            <>
                                                                <Clock className="h-3 w-3 mr-1" />
                                                                معلقة
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Clock className="h-3 w-3 mr-1" />
                                                                في الانتظار
                                                            </>
                                                        )}
                                                    </Badge>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <div className="mt-4 pt-4 border-t">
                                <p className="text-sm text-muted-foreground">
                                    <strong>ملاحظة:</strong> هذه الكوينز معلقة حتى يتم تأكيد تسليم الطلب من المورد. بعد التأكيد، سيتم إضافتها إلى رصيدك.
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Transactions Table */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <FileText className="h-5 w-5" />
                            سجل المعاملات
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {transactions.data && transactions.data.length === 0 ? (
                            <div className="text-center py-8 text-muted-foreground">
                                <Coins className="h-12 w-12 mx-auto mb-4 opacity-50" />
                                <p>لا توجد معاملات حتى الآن</p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">التاريخ</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">النوع</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">الكمية</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">الوصف</th>
                                            <th className="text-right py-3 px-4 text-sm font-medium text-muted-foreground">الطلب</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {transactions.data && transactions.data.map((transaction) => (
                                            <tr key={transaction.id} className="border-b hover:bg-gray-50">
                                                <td className="py-3 px-4 text-sm">
                                                    <div className="flex items-center gap-2">
                                                        <Calendar className="h-4 w-4 text-muted-foreground" />
                                                        {format(new Date(transaction.created_at), 'yyyy-MM-dd HH:mm', { locale: ar })}
                                                    </div>
                                                </td>
                                                <td className="py-3 px-4">
                                                    <Badge
                                                        variant={transaction.type === 'credit' ? 'default' : 'destructive'}
                                                        className={
                                                            transaction.type === 'credit'
                                                                ? 'bg-green-100 text-green-800 hover:bg-green-100'
                                                                : 'bg-red-100 text-red-800 hover:bg-red-100'
                                                        }
                                                    >
                                                        {transaction.type === 'credit' ? (
                                                            <>
                                                                <ArrowUpRight className="h-3 w-3 mr-1" />
                                                                إضافة
                                                            </>
                                                        ) : (
                                                            <>
                                                                <ArrowDownRight className="h-3 w-3 mr-1" />
                                                                خصم
                                                            </>
                                                        )}
                                                    </Badge>
                                                </td>
                                                <td className="py-3 px-4">
                                                    <span className={`font-semibold ${transaction.type === 'credit' ? 'text-green-600' : 'text-red-600'
                                                        }`}>
                                                        {transaction.type === 'credit' ? '+' : '-'}{transaction.coins_amount}
                                                    </span>
                                                </td>
                                                <td className="py-3 px-4 text-sm text-muted-foreground">
                                                    {transaction.description}
                                                </td>
                                                <td className="py-3 px-4">
                                                    {transaction.order ? (
                                                        <Button
                                                            variant="link"
                                                            size="sm"
                                                            className="h-auto p-0"
                                                            onClick={() => router.get(`/orders/${transaction.order?.id}`)}
                                                        >
                                                            #{transaction.order.order_number}
                                                        </Button>
                                                    ) : (
                                                        <span className="text-muted-foreground text-sm">-</span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {/* Pagination for Transactions */}
                        {transactions.links && transactions.links.length > 3 && (
                            <div className="mt-4 pt-4 border-t flex items-center justify-between">
                                <div className="text-sm text-muted-foreground">
                                    {t('Showing')} <span className="font-medium">{transactions.from || 0}</span> {t('to')} <span className="font-medium">{transactions.to || 0}</span> {t('of')} <span className="font-medium">{transactions.total || 0}</span> {t('transactions')}
                                </div>
                                <div className="flex gap-1">
                                    {transactions.links.map((link: any, i: number) => {
                                        const isTextLink = link.label === "&laquo; Previous" || link.label === "Next &raquo;" || link.label.includes('Previous') || link.label.includes('Next');
                                        const label = link.label.replace("&laquo; ", "").replace(" &raquo;", "");

                                        return (
                                            <Button
                                                key={`transactions-pagination-${i}`}
                                                variant={link.active ? 'default' : 'outline'}
                                                size={isTextLink ? "sm" : "icon"}
                                                className={isTextLink ? "px-3" : "h-8 w-8"}
                                                disabled={!link.url}
                                                onClick={() => link.url && router.get(link.url, {}, { preserveState: true, preserveScroll: true })}
                                            >
                                                {isTextLink ? label : <span dangerouslySetInnerHTML={{ __html: link.label }} />}
                                            </Button>
                                        );
                                    })}
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </PageTemplate>
    );
}
