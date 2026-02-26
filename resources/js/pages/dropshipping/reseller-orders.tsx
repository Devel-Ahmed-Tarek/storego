import React from 'react';
import { PageTemplate } from '@/components/page-template';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from 'react-i18next';
import { usePage } from '@inertiajs/react';
import { Package, PackageSearch, User, MapPin, Phone, Calendar } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';
import { getImageUrl } from '@/utils/image-helper';

export default function ResellerDropshippingOrders() {
  const { t } = useTranslation();
  const { orders } = usePage().props as any;

  const getStatusBadge = (status: string) => {
    const statusMap: Record<string, { label: string; variant: any; color: string }> = {
      pending_confirmation: { label: t('Pending Confirmation'), variant: 'outline', color: 'text-yellow-600' },
      confirmed: { label: t('Confirmed'), variant: 'default', color: 'text-blue-600' },
      rejected: { label: t('Rejected'), variant: 'destructive', color: 'text-red-600' },
      shipped: { label: t('Shipped'), variant: 'default', color: 'text-purple-600' },
      delivered: { label: t('Delivered'), variant: 'default', color: 'text-green-600' },
      cancelled: { label: t('Cancelled'), variant: 'destructive', color: 'text-gray-600' },
    };
    const statusInfo = statusMap[status] || statusMap.pending_confirmation;
    return <Badge variant={statusInfo.variant}>{statusInfo.label}</Badge>;
  };

  const getStatusTimeline = (item: any) => {
    const timeline = [];
    
    if (item.created_at) {
      timeline.push({
        label: t('Order Created'),
        date: item.created_at,
        status: 'completed',
      });
    }
    
    if (item.confirmed_at) {
      timeline.push({
        label: t('Confirmed by Supplier'),
        date: item.confirmed_at,
        status: 'completed',
      });
    } else if (item.rejected_at) {
      timeline.push({
        label: t('Rejected by Supplier'),
        date: item.rejected_at,
        status: 'rejected',
      });
    }
    
    if (item.shipping_managed_at) {
      timeline.push({
        label: t('Shipping Managed'),
        date: item.shipping_managed_at,
        status: 'completed',
      });
    }
    
    if (item.shipped_at) {
      timeline.push({
        label: t('Shipped'),
        date: item.shipped_at,
        status: 'completed',
      });
    }
    
    if (item.delivered_at) {
      timeline.push({
        label: t('Delivered'),
        date: item.delivered_at,
        status: 'completed',
      });
    }
    
    return timeline;
  };

  return (
    <PageTemplate
      title={t('My Dropshipping Orders')}
      description={t('Track all dropshipping products in your orders')}
      url="/dropshipping/reseller-orders"
    >
      <div className="space-y-6">
        {orders.map((order: any) => (
          <Card key={order.order_id}>
            <CardHeader>
              <div className="flex items-center justify-between">
                <div>
                  <CardTitle className="text-lg">
                    {t('Order')} #{order.order_number}
                  </CardTitle>
                  <p className="text-sm text-muted-foreground mt-1">
                    <Calendar className="h-3 w-3 inline mr-1" />
                    {new Date(order.created_at).toLocaleString()}
                  </p>
                </div>
                <Badge variant="outline">
                  {formatCurrency(order.total_amount)}
                </Badge>
              </div>
            </CardHeader>
            <CardContent className="space-y-4">
              {/* Customer Information */}
              {order.customer && (
                <div className="bg-gray-50 p-4 rounded-md">
                  <p className="text-sm font-medium mb-3">{t('Customer Information')}</p>
                  <div className="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm">
                    <div className="flex items-center gap-2">
                      <User className="h-4 w-4 text-muted-foreground" />
                      <div>
                        <span className="text-muted-foreground">{t('Name')}: </span>
                        <span className="font-medium">{order.customer.name}</span>
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      <Phone className="h-4 w-4 text-muted-foreground" />
                      <div>
                        <span className="text-muted-foreground">{t('Phone')}: </span>
                        <span className="font-medium">{order.customer.phone}</span>
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      <MapPin className="h-4 w-4 text-muted-foreground" />
                      <div>
                        <span className="text-muted-foreground">{t('Address')}: </span>
                        <span className="font-medium">{order.customer.address}</span>
                      </div>
                    </div>
                  </div>
                </div>
              )}

              {/* Dropshipping Items */}
              <div className="space-y-3">
                <p className="text-sm font-medium">{t('Dropshipping Products')}</p>
                {order.dropshipping_items.map((item: any) => (
                  <Card key={item.id} className="border-l-4 border-l-primary">
                    <CardContent className="p-4">
                      <div className="flex items-start gap-4">
                        {item.product?.image && (
                          <img
                            src={getImageUrl(item.product.image)}
                            alt={item.product.name}
                            className="w-20 h-20 object-cover rounded-md"
                          />
                        )}
                        <div className="flex-1">
                          <div className="flex items-start justify-between mb-2">
                            <div>
                              <h4 className="font-semibold">{item.product?.name}</h4>
                              <p className="text-sm text-muted-foreground">
                                {t('Supplier')}: {item.supplier?.store_name} ({item.supplier?.user_name})
                              </p>
                            </div>
                            {getStatusBadge(item.status)}
                          </div>

                          <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm mb-3">
                            <div>
                              <span className="text-muted-foreground">{t('Quantity')}: </span>
                              <span className="font-medium">{item.quantity}</span>
                            </div>
                            <div>
                              <span className="text-muted-foreground">{t('Price')}: </span>
                              <span className="font-medium">
                                {formatCurrency(item.reseller_price)} ({item.reseller_currency})
                              </span>
                            </div>
                            <div>
                              <span className="text-muted-foreground">{t('Profit Coins')}: </span>
                              <span className="font-medium">{item.profit_coins} {t('Coins')}</span>
                            </div>
                            <div>
                              <span className="text-muted-foreground">{t('Total')}: </span>
                              <span className="font-medium">
                                {formatCurrency(item.reseller_price * item.quantity)} ({item.reseller_currency})
                              </span>
                            </div>
                          </div>

                          {/* Tracking Number */}
                          {item.tracking_number && (
                            <div className="bg-blue-50 p-3 rounded-md mb-3">
                              <div className="flex items-center gap-2">
                                <PackageSearch className="h-4 w-4 text-blue-600" />
                                <span className="text-sm font-medium text-blue-900">{t('Tracking Number')}: </span>
                                <span className="font-semibold text-blue-900">{item.tracking_number}</span>
                              </div>
                              {item.shipping_managed_at && (
                                <p className="text-xs text-blue-700 mt-1">
                                  {t('Shipping managed at')}: {new Date(item.shipping_managed_at).toLocaleString()}
                                </p>
                              )}
                            </div>
                          )}

                          {/* Rejection Reason */}
                          {item.status === 'rejected' && item.rejection_reason && (
                            <div className="bg-red-50 p-3 rounded-md mb-3">
                              <p className="text-sm font-medium text-red-900 mb-1">{t('Rejection Reason')}</p>
                              <p className="text-sm text-red-800">{item.rejection_reason}</p>
                              {item.rejected_at && (
                                <p className="text-xs text-red-700 mt-1">
                                  {t('Rejected at')}: {new Date(item.rejected_at).toLocaleString()}
                                </p>
                              )}
                            </div>
                          )}

                          {/* Status Timeline */}
                          <div className="mt-3 pt-3 border-t">
                            <p className="text-xs font-medium text-muted-foreground mb-2">{t('Status Timeline')}</p>
                            <div className="space-y-2">
                              {getStatusTimeline(item).map((timeline, index) => (
                                <div key={index} className="flex items-center gap-2 text-xs">
                                  <div className={`w-2 h-2 rounded-full ${
                                    timeline.status === 'rejected' ? 'bg-red-500' : 'bg-green-500'
                                  }`} />
                                  <span className="text-muted-foreground">{timeline.label}:</span>
                                  <span className="font-medium">
                                    {new Date(timeline.date).toLocaleString()}
                                  </span>
                                </div>
                              ))}
                            </div>
                          </div>
                        </div>
                      </div>
                    </CardContent>
                  </Card>
                ))}
              </div>
            </CardContent>
          </Card>
        ))}

        {orders.length === 0 && (
          <div className="text-center py-12">
            <Package className="h-12 w-12 mx-auto text-muted-foreground mb-4" />
            <p className="text-muted-foreground">{t('No dropshipping orders found')}</p>
          </div>
        )}
      </div>
    </PageTemplate>
  );
}
