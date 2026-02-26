import React from 'react';
import { PageTemplate } from '@/components/page-template';
import { ArrowLeft, Edit, Package, User, CreditCard, Truck, MapPin, PackageSearch, AlertCircle } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Separator } from '@/components/ui/separator';
import { useTranslation } from 'react-i18next';
import { router } from '@inertiajs/react';
import { formatCurrency } from '@/utils/helpers';
import { usePermissions } from '@/hooks/usePermissions';
import { getImageUrl } from '@/utils/image-helper';
import SideupShipping from '@/components/sideup-shipping';

interface OrderShowProps {
  order: {
    id: number;
    orderNumber: string;
    date: string;
    status: string;
    paymentStatus: string;
    paymentMethod: string;
    customer: {
      name: string;
      email: string;
      phone: string;
    };
    shippingAddress: {
      name: string;
      street: string;
      city: string;
      state: string;
      zip: string;
      country: string;
      countryCode?: string;  // Country code (e.g., 'EG')
    };
    // Selected shipping from checkout
    selectedCourierId?: string | number;
    selectedCourierName?: string;
    selectedShippingPrice?: number;
    items: Array<{
      id: number;
      product_id: number;
      name: string;
      sku: string;
      quantity: number;
      price: number;
      image: string;
      is_dropshipping?: boolean;
      dropshipping_status?: string;
      dropshipping_tracking_number?: string;
      dropshipping_rejection_reason?: string;
      dropshipping_supplier?: {
        store_name: string;
        user_name: string;
      };
      dropshipping_timeline?: {
        created_at: string;
        confirmed_at?: string;
        rejected_at?: string;
        shipping_managed_at?: string;
        shipped_at?: string;
        delivered_at?: string;
      };
    }>;
    summary: {
      subtotal: number;
      shipping: number;
      tax: number;
      discount: number;
      total: number;
    };
    shippingMethod: string;
    trackingNumber?: string;
    sideup?: {
      isSynced: boolean;
      canSync: boolean;
      canCancel: boolean;
      orderId: number | null;
      shipmentCode: string | null;
      trackingCode: string | null;
      status: string | null;
      statusLabel: string | null;
      courier: string | null;
      isInternational: boolean;
      syncedAt: string | null;
    };
  };
  sideupEnabled?: boolean;
  sideupAllowedCouriers?: string[];
  allItemsDropshipping?: boolean;
}

export default function ShowOrder({ order, sideupEnabled = false, sideupAllowedCouriers = [], allItemsDropshipping = false }: OrderShowProps) {
  const { t } = useTranslation();

  const { hasPermission } = usePermissions();

  const pageActions = [
    {
      label: t('Back'),
      icon: <ArrowLeft className="h-4 w-4" />,
      variant: 'outline' as const,
      onClick: () => router.visit(route('orders.index'))
    }
  ];
  
  if (hasPermission('edit-orders')) {
    pageActions.push({
      label: t('Edit Order'),
      icon: <Edit className="h-4 w-4" />,
      variant: 'default' as const,
      onClick: () => router.visit(route('orders.edit', order.id))
    });
  }

  return (
    <PageTemplate 
      title={t('Order Details')}
      url="/orders/show"
      actions={pageActions}
      breadcrumbs={[
        { title: t('Dashboard'), href: route('dashboard') },
        { title: t('Order Management'), href: route('orders.index') },
        { title: t('Order Details') }
      ]}
    >
      <div className="space-y-6">
        <div className="grid gap-6 md:grid-cols-3">
          <Card className="md:col-span-2">
            <CardHeader>
              <div className="flex items-center justify-between">
                <CardTitle>{t('Order {{number}}', { number: order.orderNumber })}</CardTitle>
                <Badge variant={order.status.toLowerCase() === 'completed' ? 'default' : 'secondary'}>{order.status}</Badge>
              </div>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div>
                  <p className="text-sm font-medium text-muted-foreground">{t('Order Date')}</p>
                  <p>{order.date}</p>
                </div>
                <div>
                  <p className="text-sm font-medium text-muted-foreground">{t('Payment Method')}</p>
                  <p>{order.paymentMethod}</p>
                </div>
                <div>
                  <p className="text-sm font-medium text-muted-foreground">{t('Payment Status')}</p>
                  <Badge variant={order.paymentStatus.toLowerCase() === 'paid' ? 'default' : 'secondary'}>{order.paymentStatus}</Badge>
                </div>
                <div>
                  <p className="text-sm font-medium text-muted-foreground">{t('Fulfillment Status')}</p>
                  <Badge variant={order.status.toLowerCase() === 'delivered' ? 'default' : 'secondary'}>{order.status}</Badge>
                </div>
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>{t('Order Summary')}</CardTitle>
            </CardHeader>
            <CardContent className="space-y-3">
              <div className="flex justify-between">
                <span className="text-sm">{t('Subtotal')}</span>
                <span>{formatCurrency(order.summary.subtotal)}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-sm">{t('Shipping')}</span>
                <span>{formatCurrency(order.summary.shipping)}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-sm">{t('Tax')}</span>
                <span>{formatCurrency(order.summary.tax)}</span>
              </div>
              {order.summary.discount > 0 && (
                <div className="flex justify-between text-green-600">
                  <span className="text-sm">{t('Discount')}</span>
                  <span>-{formatCurrency(order.summary.discount)}</span>
                </div>
              )}
              <Separator />
              <div className="flex justify-between font-semibold">
                <span>{t('Total')}</span>
                <span>{formatCurrency(order.summary.total)}</span>
              </div>
            </CardContent>
          </Card>
        </div>

        <div className="grid gap-6 md:grid-cols-2">
          <Card>
            <CardHeader>
              <div className="flex items-center space-x-2">
                <User className="h-5 w-5" />
                <CardTitle>{t('Customer Information')}</CardTitle>
              </div>
            </CardHeader>
            <CardContent className="space-y-3">
              <div>
                <p className="font-medium">{order.customer.name}</p>
                <p className="text-sm text-muted-foreground">{order.customer.email}</p>
                {order.customer.phone && (
                  <p className="text-sm text-muted-foreground">{order.customer.phone}</p>
                )}
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <div className="flex items-center space-x-2">
                <MapPin className="h-5 w-5" />
                <CardTitle>{t('Shipping Address')}</CardTitle>
              </div>
            </CardHeader>
            <CardContent>
              <div>
                <p>{order.shippingAddress.name}</p>
                <p>{order.shippingAddress.street}</p>
                <p>{order.shippingAddress.city}, {order.shippingAddress.state} {order.shippingAddress.zip}</p>
                <p>{order.shippingAddress.country}</p>
              </div>
            </CardContent>
          </Card>
        </div>

        <Card>
          <CardHeader>
            <div className="flex items-center space-x-2">
              <Package className="h-5 w-5" />
              <CardTitle>{t('Order Items')}</CardTitle>
            </div>
          </CardHeader>
          <CardContent>
            <div className="space-y-4">
              {order.items.map((item) => {
                const getDropshippingStatusBadge = (status: string) => {
                  const statusMap: Record<string, { label: string; variant: any }> = {
                    pending_confirmation: { label: t('Pending Confirmation'), variant: 'outline' },
                    confirmed: { label: t('Confirmed'), variant: 'default' },
                    rejected: { label: t('Rejected'), variant: 'destructive' },
                    shipped: { label: t('Shipped'), variant: 'default' },
                    delivered: { label: t('Delivered'), variant: 'default' },
                    cancelled: { label: t('Cancelled'), variant: 'destructive' },
                  };
                  const statusInfo = statusMap[status] || statusMap.pending_confirmation;
                  return <Badge variant={statusInfo.variant}>{statusInfo.label}</Badge>;
                };

                return (
                  <div key={item.id} className="p-4 border rounded-lg space-y-3">
                    <div className="flex items-center space-x-4">
                      <div className="w-16 h-16 rounded-lg overflow-hidden border">
                        <img
                          src={getImageUrl(item.image)}
                          onError={(e) => {
                            (e.target as HTMLImageElement).src = '/placeholder.jpg';
                          }}
                          alt={item.name}
                          className="w-full h-full object-cover"
                        />
                      </div>
                      <div className="flex-1">
                        <div className="flex items-center gap-2">
                          <h4 className="font-medium">{item.name}</h4>
                          {item.is_dropshipping && (
                            <Badge variant="outline" className="text-xs">
                              {t('Dropshipping')}
                            </Badge>
                          )}
                        </div>
                        <p className="text-sm text-muted-foreground">{t('SKU: {{sku}}', { sku: item.sku })}</p>
                        <p className="text-sm text-muted-foreground">{t('Quantity: {{quantity}}', { quantity: item.quantity })}</p>
                      </div>
                      <div className="text-right">
                        <p className="font-medium">{formatCurrency(item.price)}</p>
                        <p className="text-sm text-muted-foreground">
                          {t('{{total}} total', { total: formatCurrency(item.price * item.quantity) })}
                        </p>
                      </div>
                    </div>

                    {/* Dropshipping Status Section */}
                    {item.is_dropshipping && item.dropshipping_status && (
                      <div className="pt-3 border-t bg-gray-50 p-3 rounded-md">
                        <div className="flex items-center justify-between mb-2">
                          <div className="flex items-center gap-2">
                            <Package className="h-4 w-4 text-primary" />
                            <span className="text-sm font-medium">{t('Dropshipping Status')}</span>
                          </div>
                          {getDropshippingStatusBadge(item.dropshipping_status)}
                        </div>

                        {item.dropshipping_supplier && (
                          <div className="text-xs text-muted-foreground mb-2">
                            {t('Supplier')}: {item.dropshipping_supplier.store_name} ({item.dropshipping_supplier.user_name})
                          </div>
                        )}

                        {item.dropshipping_tracking_number && (
                          <div className="flex items-center gap-2 text-sm mb-2">
                            <PackageSearch className="h-4 w-4 text-blue-600" />
                            <span className="text-muted-foreground">{t('Tracking Number')}:</span>
                            <span className="font-semibold">{item.dropshipping_tracking_number}</span>
                          </div>
                        )}

                        {item.dropshipping_rejection_reason && (
                          <div className="bg-red-50 p-2 rounded-md mb-2">
                            <div className="flex items-center gap-2 mb-1">
                              <AlertCircle className="h-4 w-4 text-red-600" />
                              <span className="text-sm font-medium text-red-900">{t('Rejection Reason')}</span>
                            </div>
                            <p className="text-sm text-red-800">{item.dropshipping_rejection_reason}</p>
                          </div>
                        )}

                        {item.dropshipping_timeline && (
                          <div className="mt-2">
                            <p className="text-xs font-medium text-muted-foreground mb-1">{t('Status Timeline')}</p>
                            <div className="space-y-1">
                              {item.dropshipping_timeline.created_at && (
                                <div className="flex items-center gap-2 text-xs">
                                  <div className="w-2 h-2 rounded-full bg-green-500" />
                                  <span className="text-muted-foreground">{t('Order Created')}:</span>
                                  <span className="font-medium">{new Date(item.dropshipping_timeline.created_at).toLocaleString()}</span>
                                </div>
                              )}
                              {item.dropshipping_timeline.confirmed_at && (
                                <div className="flex items-center gap-2 text-xs">
                                  <div className="w-2 h-2 rounded-full bg-blue-500" />
                                  <span className="text-muted-foreground">{t('Confirmed by Supplier')}:</span>
                                  <span className="font-medium">{new Date(item.dropshipping_timeline.confirmed_at).toLocaleString()}</span>
                                </div>
                              )}
                              {item.dropshipping_timeline.rejected_at && (
                                <div className="flex items-center gap-2 text-xs">
                                  <div className="w-2 h-2 rounded-full bg-red-500" />
                                  <span className="text-muted-foreground">{t('Rejected by Supplier')}:</span>
                                  <span className="font-medium">{new Date(item.dropshipping_timeline.rejected_at).toLocaleString()}</span>
                                </div>
                              )}
                              {item.dropshipping_timeline.shipping_managed_at && (
                                <div className="flex items-center gap-2 text-xs">
                                  <div className="w-2 h-2 rounded-full bg-purple-500" />
                                  <span className="text-muted-foreground">{t('Shipping Managed')}:</span>
                                  <span className="font-medium">{new Date(item.dropshipping_timeline.shipping_managed_at).toLocaleString()}</span>
                                </div>
                              )}
                              {item.dropshipping_timeline.shipped_at && (
                                <div className="flex items-center gap-2 text-xs">
                                  <div className="w-2 h-2 rounded-full bg-purple-500" />
                                  <span className="text-muted-foreground">{t('Shipped')}:</span>
                                  <span className="font-medium">{new Date(item.dropshipping_timeline.shipped_at).toLocaleString()}</span>
                                </div>
                              )}
                              {item.dropshipping_timeline.delivered_at && (
                                <div className="flex items-center gap-2 text-xs">
                                  <div className="w-2 h-2 rounded-full bg-green-500" />
                                  <span className="text-muted-foreground">{t('Delivered')}:</span>
                                  <span className="font-medium">{new Date(item.dropshipping_timeline.delivered_at).toLocaleString()}</span>
                                </div>
                              )}
                            </div>
                          </div>
                        )}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <div className="flex items-center space-x-2">
              <Truck className="h-5 w-5" />
              <CardTitle>{t('Shipping Information')}</CardTitle>
            </div>
          </CardHeader>
          <CardContent className="space-y-3">
            <div className="flex justify-between">
              <span className="text-sm font-medium text-muted-foreground">{t('Shipping Method')}</span>
              <span>{order.shippingMethod}</span>
            </div>
            {order.trackingNumber && (
              <div className="flex justify-between">
                <span className="text-sm font-medium text-muted-foreground">{t('Tracking Number')}</span>
                <span className="font-mono">{order.trackingNumber}</span>
              </div>
            )}
            <div className="flex justify-between">
              <span className="text-sm font-medium text-muted-foreground">{t('Shipping Status')}</span>
              <Badge variant={order.status.toLowerCase() === 'delivered' ? 'default' : 'secondary'}>{order.status}</Badge>
            </div>
          </CardContent>
        </Card>

        {/* SideUp Shipping Integration */}
        {sideupEnabled && order.sideup && (
          <SideupShipping
            orderId={order.id}
            orderNumber={order.orderNumber}
            sideup={order.sideup}
            customerName={order.customer.name}
            customerPhone={order.customer.phone}
            shippingAddress={`${order.shippingAddress.street}, ${order.shippingAddress.city}`}
            shippingCity={order.shippingAddress.city}
            shippingState={order.shippingAddress.state}
            shippingCountry={order.shippingAddress.country}
            shippingCountryCode={order.shippingAddress.countryCode}
            shippingPostalCode={order.shippingAddress.zip}
            paymentMethod={order.paymentMethod}
            totalAmount={order.summary.total}
            allowedCouriers={sideupAllowedCouriers}
            selectedCourierId={order.selectedCourierId}
            selectedCourierName={order.selectedCourierName}
            selectedShippingPrice={order.selectedShippingPrice}
          />
        )}
        
        {/* Message when all items are dropshipping */}
        {allItemsDropshipping && (
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <Truck className="h-5 w-5" />
                {t('Shipping')}
              </CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-center py-4">
                <PackageSearch className="h-12 w-12 mx-auto text-blue-500 mb-4" />
                <p className="text-muted-foreground">
                  {t('All items in this order are dropshipping products.')}
                </p>
                <p className="text-sm text-muted-foreground mt-2">
                  {t('The suppliers will handle shipping for these items directly to the customer.')}
                </p>
              </div>
            </CardContent>
          </Card>
        )}

        <Card>
          <CardHeader>
            <CardTitle>{t('Order Timeline')}</CardTitle>
          </CardHeader>
          <CardContent>
            <div className="space-y-4">
              {order.timeline?.map((timeline, index) => (
                <div key={index} className="flex items-center space-x-3">
                  <div className={`w-3 h-3 rounded-full ${timeline.completed ? 'bg-green-500' : 'bg-gray-300'}`} />
                  <div className="flex-1">
                    <p className="font-medium">{t(timeline.status)}</p>
                    <p className="text-sm text-muted-foreground">
                      {timeline.date || t('Pending')}
                    </p>
                  </div>
                </div>
              )) || (
                <p className="text-muted-foreground">{t('No timeline data available')}</p>
              )}
            </div>
          </CardContent>
        </Card>
      </div>
    </PageTemplate>
  );
}