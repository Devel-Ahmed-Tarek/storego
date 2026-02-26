import React, { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { 
  Coins, 
  TrendingUp, 
  TrendingDown, 
  ShoppingCart,
  Store,
  BarChart3,
  Users,
  Calendar,
  ArrowUpRight,
  ArrowDownRight,
  Eye,
  Download
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { router } from '@inertiajs/react';
import {
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  Legend,
  ResponsiveContainer,
  LineChart,
  Line
} from 'recharts';

interface Overview {
  total_stores_with_coins: number;
  total_coins_distributed: number;
  total_coins_used: number;
  total_coins_balance: number;
  total_transactions: number;
  average_usage_percentage: number;
}

interface PlanStat {
  id: number;
  name: string;
  coins_amount: number;
  coins_per_order: number;
  stores_count: number;
  total_coins_distributed: number;
  total_coins_used: number;
  total_coins_balance: number;
  total_orders: number;
}

interface StoreStat {
  id: number;
  name: string;
  user_name: string;
  user_email: string;
  plan_name: string;
  plan_id: number;
  coins_balance: number;
  total_coins: number;
  used_coins: number;
  coins_per_order: number;
  usage_percentage: number;
  remaining_orders: number;
  orders_count: number;
  created_at: string;
}

interface MonthlyStat {
  month: string;
  month_name: string;
  credits: number;
  debits: number;
  transactions_count: number;
}

interface Props {
  overview: Overview;
  plansStats: PlanStat[];
  topStoresByUsage: StoreStat[];
  transactionsStats: {
    total_credits: number;
    total_debits: number;
    credits_count: number;
    debits_count: number;
  };
  monthlyStats: MonthlyStat[];
  allStores: StoreStat[];
}

export default function CoinsAdminStats({ 
  overview, 
  plansStats, 
  topStoresByUsage, 
  transactionsStats, 
  monthlyStats,
  allStores 
}: Props) {
  const { t } = useTranslation();
  const [selectedTab, setSelectedTab] = useState('overview');

  return (
    <PageTemplate
      title="إحصائيات نظام الكوينز"
      description="عرض شامل لإحصائيات نظام الكوينز في النظام"
      url="/admin/coins/stats"
      breadcrumbs={[
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'إحصائيات الكوينز' }
      ]}
    >
      <div className="space-y-6">
        {/* Overview Cards */}
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">المتاجر المستخدمة للكوينز</CardTitle>
              <Store className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{overview.total_stores_with_coins}</div>
              <p className="text-xs text-muted-foreground">متجر نشط</p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">إجمالي الكوينز الموزعة</CardTitle>
              <TrendingUp className="h-4 w-4 text-green-600" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold text-green-600">{overview.total_coins_distributed.toLocaleString()}</div>
              <p className="text-xs text-muted-foreground">كوينز</p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">إجمالي الكوينز المستخدمة</CardTitle>
              <TrendingDown className="h-4 w-4 text-red-600" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold text-red-600">{overview.total_coins_used.toLocaleString()}</div>
              <p className="text-xs text-muted-foreground">
                {overview.average_usage_percentage}% من الموزعة
              </p>
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">إجمالي الرصيد المتبقي</CardTitle>
              <Coins className="h-4 w-4 text-blue-600" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold text-blue-600">{overview.total_coins_balance.toLocaleString()}</div>
              <p className="text-xs text-muted-foreground">كوينز متبقية</p>
            </CardContent>
          </Card>
        </div>

        {/* Tabs */}
        <Tabs value={selectedTab} onValueChange={setSelectedTab} className="space-y-4">
          <TabsList>
            <TabsTrigger value="overview">نظرة عامة</TabsTrigger>
            <TabsTrigger value="plans">حسب الخطة</TabsTrigger>
            <TabsTrigger value="stores">المتاجر</TabsTrigger>
            <TabsTrigger value="monthly">إحصائيات شهرية</TabsTrigger>
          </TabsList>

          {/* Overview Tab */}
          <TabsContent value="overview" className="space-y-4">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {/* Transactions Stats */}
              <Card>
                <CardHeader>
                  <CardTitle>إحصائيات المعاملات</CardTitle>
                </CardHeader>
                <CardContent>
                  <div className="space-y-4">
                    <div className="flex items-center justify-between p-3 bg-green-50 rounded-lg">
                      <div className="flex items-center gap-2">
                        <ArrowUpRight className="h-5 w-5 text-green-600" />
                        <span className="font-medium">إجمالي الإضافات</span>
                      </div>
                      <div className="text-right">
                        <div className="text-xl font-bold text-green-600">
                          {transactionsStats.total_credits.toLocaleString()}
                        </div>
                        <div className="text-xs text-muted-foreground">
                          {transactionsStats.credits_count} معاملة
                        </div>
                      </div>
                    </div>
                    <div className="flex items-center justify-between p-3 bg-red-50 rounded-lg">
                      <div className="flex items-center gap-2">
                        <ArrowDownRight className="h-5 w-5 text-red-600" />
                        <span className="font-medium">إجمالي الخصومات</span>
                      </div>
                      <div className="text-right">
                        <div className="text-xl font-bold text-red-600">
                          {transactionsStats.total_debits.toLocaleString()}
                        </div>
                        <div className="text-xs text-muted-foreground">
                          {transactionsStats.debits_count} معاملة
                        </div>
                      </div>
                    </div>
                  </div>
                </CardContent>
              </Card>

              {/* Top Stores */}
              <Card>
                <CardHeader>
                  <CardTitle>أكثر المتاجر استهلاكاً</CardTitle>
                </CardHeader>
                <CardContent>
                  <div className="space-y-3">
                    {topStoresByUsage.slice(0, 5).map((store, index) => (
                      <div key={store.id} className="flex items-center justify-between p-3 border rounded-lg">
                        <div className="flex items-center gap-3">
                          <div className={`w-8 h-8 rounded-full flex items-center justify-center text-sm font-bold ${
                            index === 0 ? 'bg-yellow-100 text-yellow-700' :
                            index === 1 ? 'bg-gray-100 text-gray-700' :
                            index === 2 ? 'bg-orange-100 text-orange-700' :
                            'bg-blue-100 text-blue-700'
                          }`}>
                            {index + 1}
                          </div>
                          <div>
                            <p className="font-medium">{store.name}</p>
                            <p className="text-xs text-muted-foreground">{store.user_name}</p>
                          </div>
                        </div>
                        <div className="text-right">
                          <div className="text-sm font-bold text-red-600">
                            {store.used_coins.toLocaleString()}
                          </div>
                          <div className="text-xs text-muted-foreground">
                            {store.usage_percentage}%
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                </CardContent>
              </Card>
            </div>

            {/* Monthly Chart */}
            <Card>
              <CardHeader>
                <CardTitle>الإحصائيات الشهرية</CardTitle>
              </CardHeader>
              <CardContent>
                <ResponsiveContainer width="100%" height={300}>
                  <BarChart data={monthlyStats}>
                    <CartesianGrid strokeDasharray="3 3" />
                    <XAxis dataKey="month_name" />
                    <YAxis />
                    <Tooltip />
                    <Legend />
                    <Bar dataKey="credits" fill="#10b981" name="إضافات" />
                    <Bar dataKey="debits" fill="#ef4444" name="خصومات" />
                  </BarChart>
                </ResponsiveContainer>
              </CardContent>
            </Card>
          </TabsContent>

          {/* Plans Tab */}
          <TabsContent value="plans" className="space-y-4">
            <Card>
              <CardHeader>
                <CardTitle>إحصائيات حسب الخطة</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="overflow-x-auto">
                  <table className="w-full">
                    <thead>
                      <tr className="border-b">
                        <th className="text-right py-3 px-4 text-sm font-medium">الخطة</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">عدد المتاجر</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">كوينز عند الاشتراك</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">لكل طلب</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">موزعة</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">مستخدمة</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">متبقية</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">عدد الطلبات</th>
                      </tr>
                    </thead>
                    <tbody>
                      {plansStats.map((plan) => (
                        <tr key={plan.id} className="border-b hover:bg-gray-50">
                          <td className="py-3 px-4">
                            <div className="font-medium">{plan.name}</div>
                          </td>
                          <td className="py-3 px-4 text-center">{plan.stores_count}</td>
                          <td className="py-3 px-4 text-center">{plan.coins_amount}</td>
                          <td className="py-3 px-4 text-center">{plan.coins_per_order}</td>
                          <td className="py-3 px-4 text-center text-green-600 font-medium">
                            {plan.total_coins_distributed.toLocaleString()}
                          </td>
                          <td className="py-3 px-4 text-center text-red-600 font-medium">
                            {plan.total_coins_used.toLocaleString()}
                          </td>
                          <td className="py-3 px-4 text-center text-blue-600 font-medium">
                            {plan.total_coins_balance.toLocaleString()}
                          </td>
                          <td className="py-3 px-4 text-center">{plan.total_orders}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          {/* Stores Tab */}
          <TabsContent value="stores" className="space-y-4">
            <Card>
              <CardHeader>
                <div className="flex items-center justify-between">
                  <CardTitle>جميع المتاجر</CardTitle>
                  <Badge variant="outline">{allStores.length} متجر</Badge>
                </div>
              </CardHeader>
              <CardContent>
                <div className="overflow-x-auto">
                  <table className="w-full">
                    <thead>
                      <tr className="border-b">
                        <th className="text-right py-3 px-4 text-sm font-medium">المتجر</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">المالك</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">الخطة</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">الرصيد</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">موزعة</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">مستخدمة</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">% الاستهلاك</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">طلبات متبقية</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">عدد الطلبات</th>
                        <th className="text-right py-3 px-4 text-sm font-medium">إجراءات</th>
                      </tr>
                    </thead>
                    <tbody>
                      {allStores.map((store) => (
                        <tr key={store.id} className="border-b hover:bg-gray-50">
                          <td className="py-3 px-4">
                            <div className="font-medium">{store.name}</div>
                          </td>
                          <td className="py-3 px-4">
                            <div>{store.user_name}</div>
                            <div className="text-xs text-muted-foreground">{store.user_email}</div>
                          </td>
                          <td className="py-3 px-4">
                            <Badge variant="outline">{store.plan_name}</Badge>
                          </td>
                          <td className="py-3 px-4 text-center">
                            <span className="font-medium text-blue-600">{store.coins_balance}</span>
                          </td>
                          <td className="py-3 px-4 text-center text-green-600">
                            {store.total_coins.toLocaleString()}
                          </td>
                          <td className="py-3 px-4 text-center text-red-600">
                            {store.used_coins.toLocaleString()}
                          </td>
                          <td className="py-3 px-4 text-center">
                            <Badge 
                              variant={store.usage_percentage > 80 ? 'destructive' : 
                                      store.usage_percentage > 50 ? 'default' : 'secondary'}
                            >
                              {store.usage_percentage}%
                            </Badge>
                          </td>
                          <td className="py-3 px-4 text-center">
                            <span className={store.remaining_orders < 10 ? 'text-red-600 font-medium' : ''}>
                              {store.remaining_orders}
                            </span>
                          </td>
                          <td className="py-3 px-4 text-center">{store.orders_count}</td>
                          <td className="py-3 px-4">
                            <Button
                              variant="ghost"
                              size="sm"
                              onClick={() => router.visit(`/stores/${store.id}`)}
                            >
                              <Eye className="h-4 w-4" />
                            </Button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          {/* Monthly Tab */}
          <TabsContent value="monthly" className="space-y-4">
            <Card>
              <CardHeader>
                <CardTitle>الإحصائيات الشهرية التفصيلية</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="space-y-4">
                  {monthlyStats.map((stat) => (
                    <div key={stat.month} className="p-4 border rounded-lg">
                      <div className="flex items-center justify-between mb-3">
                        <h3 className="font-semibold">{stat.month_name}</h3>
                        <Badge variant="outline">{stat.transactions_count} معاملة</Badge>
                      </div>
                      <div className="grid grid-cols-2 gap-4">
                        <div className="p-3 bg-green-50 rounded-lg">
                          <div className="text-sm text-muted-foreground mb-1">إضافات</div>
                          <div className="text-xl font-bold text-green-600">
                            {stat.credits.toLocaleString()}
                          </div>
                        </div>
                        <div className="p-3 bg-red-50 rounded-lg">
                          <div className="text-sm text-muted-foreground mb-1">خصومات</div>
                          <div className="text-xl font-bold text-red-600">
                            {stat.debits.toLocaleString()}
                          </div>
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader>
                <CardTitle>رسم بياني للإحصائيات الشهرية</CardTitle>
              </CardHeader>
              <CardContent>
                <ResponsiveContainer width="100%" height={400}>
                  <LineChart data={monthlyStats}>
                    <CartesianGrid strokeDasharray="3 3" />
                    <XAxis dataKey="month_name" />
                    <YAxis />
                    <Tooltip />
                    <Legend />
                    <Line type="monotone" dataKey="credits" stroke="#10b981" strokeWidth={2} name="إضافات" />
                    <Line type="monotone" dataKey="debits" stroke="#ef4444" strokeWidth={2} name="خصومات" />
                  </LineChart>
                </ResponsiveContainer>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>
    </PageTemplate>
  );
}
