import React, { useState, useEffect } from 'react';
import { PageTemplate } from '@/components/page-template';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import { Package, CheckCircle, Truck, X, PackageSearch, RefreshCw, FileText, Loader2, Send, MapPin, Globe } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';
import { toast } from '@/components/custom-toast';
import axios from 'axios';

interface SideupData {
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
}

interface DeliveryAddress {
  name: string;
  phone: string;
  address: string;
  city: string;
  state: string;
  postal_code: string;
  country: string;
  country_code?: string;
}

interface DropshippingOrder {
  id: number;
  order_number: string;
  order_id: number;
  product: {
    id: number;
    name: string;
    image: string;
  };
  reseller: {
    store_name: string;
    user_name: string;
  };
  customer: {
    name: string;
    phone: string;
    address: string;
  };
  quantity: number;
  supplier_price: number;
  supplier_currency: string;
  reseller_price: number;
  reseller_currency: string;
  profit_coins: number;
  status: string;
  tracking_number: string | null;
  rejection_reason: string | null;
  confirmed_at: string | null;
  rejected_at: string | null;
  shipped_at: string | null;
  shipping_managed_at: string | null;
  delivered_at: string | null;
  created_at: string;
  sideup: SideupData;
  delivery_address: DeliveryAddress;
  // Pre-selected shipping from checkout
  selected_courier_name?: string;
  selected_shipping_price?: number;
}

interface Zone {
  id: number;
  name: string;
  name_ar?: string;
}

interface Area {
  id: number;
  name: string;
  name_ar?: string;
}

interface Courier {
  id: number;
  name: string;
  logo?: string;
}

export default function SupplierDropshippingOrders() {
  const { t } = useTranslation();
  const { orders, sideupEnabled } = usePage().props as { orders: DropshippingOrder[]; sideupEnabled: boolean };
  
  // Basic dialogs
  const [rejectDialogOpen, setRejectDialogOpen] = useState(false);
  const [shippingDialogOpen, setShippingDialogOpen] = useState(false);
  const [selectedOrderId, setSelectedOrderId] = useState<number | null>(null);
  const [rejectionReason, setRejectionReason] = useState('');
  const [trackingNumber, setTrackingNumber] = useState('');
  
  // SideUp dialogs
  const [sideupDialogOpen, setSideupDialogOpen] = useState(false);
  const [awbDialogOpen, setAwbDialogOpen] = useState(false);
  const [awbHtml, setAwbHtml] = useState('');
  
  // SideUp form state
  const [sideupLoading, setSideupLoading] = useState(false);
  const [zones, setZones] = useState<Zone[]>([]);
  const [areas, setAreas] = useState<Area[]>([]);
  const [couriers, setCouriers] = useState<Courier[]>([]);
  const [selectedZone, setSelectedZone] = useState<string>('');
  const [selectedArea, setSelectedArea] = useState<string>('');
  const [selectedCourier, setSelectedCourier] = useState<string>('');
  const [refreshingStatus, setRefreshingStatus] = useState<number | null>(null);
  
  // International shipping state
  const [shippingType, setShippingType] = useState<'domestic' | 'international'>('domestic');
  const [selectedOrder, setSelectedOrder] = useState<DropshippingOrder | null>(null);
  const [intlCourier, setIntlCourier] = useState<string>('');
  const [intlServiceType, setIntlServiceType] = useState<string>('express');
  const [weight, setWeight] = useState<string>('1');
  
  // International couriers
  const INTERNATIONAL_COURIERS = [
    { id: 'aramex', name: 'Aramex' },
    { id: 'dhl', name: 'DHL' },
    { id: 'fedex', name: 'FedEx' },
    { id: 'ups', name: 'UPS' },
  ];

  const getStatusBadge = (status: string) => {
    const statusMap: Record<string, { label: string; variant: any; color: string }> = {
      pending_confirmation: { label: t('Pending Confirmation'), variant: 'outline', color: 'bg-yellow-100 text-yellow-800' },
      confirmed: { label: t('Confirmed'), variant: 'default', color: 'bg-blue-100 text-blue-800' },
      rejected: { label: t('Rejected'), variant: 'destructive', color: 'bg-red-100 text-red-800' },
      shipped: { label: t('Shipped'), variant: 'default', color: 'bg-indigo-100 text-indigo-800' },
      delivered: { label: t('Delivered'), variant: 'default', color: 'bg-green-100 text-green-800' },
      cancelled: { label: t('Cancelled'), variant: 'destructive', color: 'bg-gray-100 text-gray-800' },
    };
    const statusInfo = statusMap[status] || statusMap.pending_confirmation;
    return <Badge className={statusInfo.color}>{statusInfo.label}</Badge>;
  };

  const getSideupStatusBadge = (status: string | null, statusLabel: string | null) => {
    if (!status) return null;
    
    const statusMap: Record<string, string> = {
      'to_be_assigned': 'bg-yellow-100 text-yellow-800',
      'to_be_picked': 'bg-orange-100 text-orange-800',
      'picked_up': 'bg-blue-100 text-blue-800',
      'in_transit': 'bg-indigo-100 text-indigo-800',
      'out_for_delivery': 'bg-purple-100 text-purple-800',
      'delivered': 'bg-green-100 text-green-800',
      'returned': 'bg-red-100 text-red-800',
      'cancelled': 'bg-gray-100 text-gray-800',
    };
    
    return (
      <Badge className={statusMap[status] || 'bg-gray-100 text-gray-800'}>
        <Truck className="h-3 w-3 mr-1" />
        {statusLabel || status}
      </Badge>
    );
  };
  
  // Helper to extract error message from various API response formats
  const getErrorMessage = (data: any): string => {
    if (!data) return '';
    
    // Direct string message
    if (typeof data === 'string') return data;
    
    // Standard message field
    if (typeof data.message === 'string') return data.message;
    
    // SideUp format: { status: { message }, data: [...errors] }
    if (data.status?.message && typeof data.status.message === 'string') {
      return data.status.message;
    }
    
    // SideUp validation errors: { data: ['error1', 'error2'] }
    if (Array.isArray(data.data) && data.data.length > 0) {
      return data.data.filter((e: any) => typeof e === 'string').join(', ');
    }
    
    // Error field
    if (typeof data.error === 'string') return data.error;
    if (data.error?.message && typeof data.error.message === 'string') {
      return data.error.message;
    }
    
    return '';
  };

  // Load zones on mount
  useEffect(() => {
    if (sideupEnabled) {
      loadZones();
    }
  }, [sideupEnabled]);

  const loadZones = async () => {
    try {
      const response = await axios.get('/api/locations/sideup/domestic/zones');
      console.log('=== Zones API Response ===', response.data);
      if (response.data?.success && response.data?.zones) {
        console.log('Setting zones:', response.data.zones);
        // Ensure zones is an array
        const zonesData = Array.isArray(response.data.zones) ? response.data.zones : [];
        setZones(zonesData);
      } else if (Array.isArray(response.data)) {
        setZones(response.data);
      } else {
        console.warn('Zones API returned unexpected format:', response.data);
        setZones([]);
      }
    } catch (error) {
      console.error('Failed to load zones:', error);
      setZones([]);
    }
  };

  const loadAreas = async (zoneId: string) => {
    try {
      const response = await axios.get(`/api/locations/sideup/domestic/zones/${zoneId}/areas`);
      if (response.data?.success && response.data?.areas) {
        setAreas(response.data.areas);
      } else if (Array.isArray(response.data)) {
        setAreas(response.data);
      }
    } catch (error) {
      console.error('Failed to load areas:', error);
    }
  };

  const loadCouriers = async (areaId: string) => {
    try {
      const response = await axios.get(`/api/locations/sideup/domestic/areas/${areaId}/couriers`);
      if (response.data?.success && response.data?.couriers) {
        setCouriers(response.data.couriers);
      } else if (Array.isArray(response.data)) {
        setCouriers(response.data);
      }
    } catch (error) {
      console.error('Failed to load couriers:', error);
    }
  };

  const handleConfirmOrder = (orderId: number) => {
    router.post(route('dropshipping.orders.confirm', orderId), {}, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload();
      }
    });
  };

  const handleRejectOrder = (orderId: number) => {
    setSelectedOrderId(orderId);
    setRejectDialogOpen(true);
  };

  const handleConfirmReject = () => {
    if (!selectedOrderId || !rejectionReason.trim()) {
      return;
    }

    router.post(route('dropshipping.orders.reject', selectedOrderId), {
      rejection_reason: rejectionReason,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        setRejectDialogOpen(false);
        setSelectedOrderId(null);
        setRejectionReason('');
        router.reload();
      }
    });
  };

  const handleManageShipping = (orderId: number) => {
    setSelectedOrderId(orderId);
    setShippingDialogOpen(true);
  };

  const handleConfirmShipping = () => {
    if (!selectedOrderId || !trackingNumber.trim()) {
      return;
    }

    router.post(route('dropshipping.orders.manage-shipping', selectedOrderId), {
      tracking_number: trackingNumber,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        setShippingDialogOpen(false);
        setSelectedOrderId(null);
        setTrackingNumber('');
        router.reload();
      }
    });
  };

  const handleConfirmDelivery = (orderId: number) => {
    router.post(route('dropshipping.orders.confirm-delivery', orderId), {}, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload();
      }
    });
  };

  // SideUp Integration Methods
  const handleOpenSideupDialog = (order: DropshippingOrder) => {
    setSelectedOrderId(order.id);
    setSelectedOrder(order);
    setSelectedZone('');
    setSelectedArea('');
    setSelectedCourier('');
    setAreas([]);
    setCouriers([]);
    
    // Detect if international (not Saudi Arabia)
    const countryCode = order.delivery_address.country_code?.toUpperCase() || '';
    const isInternational = countryCode && !['SA', 'SAU'].includes(countryCode);
    setShippingType(isInternational ? 'international' : 'domestic');
    
    // Pre-fill courier if available
    if (order.selected_courier_name) {
      const courierName = order.selected_courier_name.split('(')[0].trim().toLowerCase();
      setIntlCourier(courierName);
    }
    
    setSideupDialogOpen(true);
  };

  const handleZoneChange = async (zoneId: string) => {
    setSelectedZone(zoneId);
    setSelectedArea('');
    setSelectedCourier('');
    setCouriers([]);
    
    if (zoneId) {
      await loadAreas(zoneId);
    } else {
      setAreas([]);
    }
  };

  const handleAreaChange = async (areaId: string) => {
    setSelectedArea(areaId);
    setSelectedCourier('');
    
    if (areaId) {
      await loadCouriers(areaId);
    } else {
      setCouriers([]);
    }
  };

  const handleCreateSideupShipment = async () => {
    if (shippingType === 'domestic') {
      // Domestic shipping validation
      if (!selectedOrderId || !selectedZone || !selectedArea || !selectedCourier) {
        toast.error(t('Please fill in all required fields'));
        return;
      }

      setSideupLoading(true);
      try {
        const response = await axios.post(route('dropshipping.orders.sideup.create', selectedOrderId), {
          zone_id: parseInt(selectedZone),
          area_id: parseInt(selectedArea),
          courier_id: parseInt(selectedCourier),
        });

        if (response.data.success) {
          toast.success(t('SideUp shipment created successfully!'));
          setSideupDialogOpen(false);
          setSelectedOrderId(null);
          setSelectedOrder(null);
          router.reload();
        } else {
          const errorMsg = getErrorMessage(response.data);
          toast.error(errorMsg || t('Failed to create shipment'));
        }
      } catch (error: any) {
        const errorMsg = getErrorMessage(error.response?.data);
        toast.error(errorMsg || t('Failed to create shipment'));
      } finally {
        setSideupLoading(false);
      }
    } else {
      // International shipping - uses the same endpoint with different params
      if (!selectedOrderId || !selectedOrder || !intlCourier) {
        toast.error(t('Please select a courier'));
        return;
      }

      setSideupLoading(true);
      try {
        const response = await axios.post(route('dropshipping.orders.sideup.create', selectedOrderId), {
          country_code: selectedOrder.delivery_address.country_code,
          city_name: selectedOrder.delivery_address.city,
          postal_code: selectedOrder.delivery_address.postal_code,
          courier: intlCourier,
          service_type: intlServiceType,
          weight: parseFloat(weight) || 1,
        });

        if (response.data.success) {
          toast.success(t('International shipment created successfully!'));
          setSideupDialogOpen(false);
          setSelectedOrderId(null);
          setSelectedOrder(null);
          router.reload();
        } else {
          const errorMsg = getErrorMessage(response.data);
          toast.error(errorMsg || t('Failed to create shipment'));
        }
      } catch (error: any) {
        const errorMsg = getErrorMessage(error.response?.data);
        toast.error(errorMsg || t('Failed to create shipment'));
      } finally {
        setSideupLoading(false);
      }
    }
  };

  const handleRefreshSideupStatus = async (orderId: number) => {
    setRefreshingStatus(orderId);
    try {
      const response = await axios.get(route('dropshipping.orders.sideup.status', orderId));
      if (response.data.success) {
        toast.success(t('Status updated'));
        router.reload();
      } else {
        const errorMsg = getErrorMessage(response.data);
        toast.error(errorMsg || t('Failed to refresh status'));
      }
    } catch (error: any) {
      const errorMsg = getErrorMessage(error.response?.data);
      toast.error(errorMsg || t('Failed to refresh status'));
    } finally {
      setRefreshingStatus(null);
    }
  };

  const handleGetAwb = async (orderId: number) => {
    try {
      const response = await axios.get(route('dropshipping.orders.sideup.awb', orderId));
      if (response.data.success && response.data.data?.awbHtml) {
        setAwbHtml(response.data.data.awbHtml);
        setAwbDialogOpen(true);
      } else {
        const errorMsg = getErrorMessage(response.data);
        toast.error(errorMsg || t('Failed to get AWB'));
      }
    } catch (error: any) {
      const errorMsg = getErrorMessage(error.response?.data);
      toast.error(errorMsg || t('Failed to get AWB'));
    }
  };

  const handlePrintAwb = () => {
    const printWindow = window.open('', '_blank');
    if (printWindow) {
      printWindow.document.write(awbHtml);
      printWindow.document.close();
      printWindow.print();
    }
  };

  return (
    <PageTemplate
      title={t('Dropshipping Orders')}
      description={t('Manage dropshipping orders from resellers')}
      url="/dropshipping/supplier-orders"
    >
      <div className="space-y-6">
        {/* SideUp Status Banner */}
        {sideupEnabled && (
          <div className="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-lg p-4 flex items-center gap-3">
            <div className="p-2 bg-blue-100 rounded-full">
              <Truck className="h-5 w-5 text-blue-600" />
            </div>
            <div>
              <p className="font-medium text-blue-800">{t('SideUp Shipping Enabled')}</p>
              <p className="text-sm text-blue-600">{t('You can create shipments directly with SideUp for your confirmed orders.')}</p>
            </div>
          </div>
        )}

        <div className="grid gap-4">
          {orders.map((order: DropshippingOrder) => (
            <Card key={order.id} className="overflow-hidden">
              <CardHeader className="bg-muted/30">
                <div className="flex items-center justify-between flex-wrap gap-2">
                  <div>
                    <CardTitle className="text-lg flex items-center gap-2">
                      <Package className="h-5 w-5 text-primary" />
                      {t('Order')} #{order.order_number}
                    </CardTitle>
                    <p className="text-sm text-muted-foreground mt-1">
                      {t('From')}: {order.reseller.store_name} • {order.created_at}
                    </p>
                  </div>
                  <div className="flex items-center gap-2 flex-wrap">
                    {getStatusBadge(order.status)}
                    {order.sideup.isSynced && getSideupStatusBadge(order.sideup.status, order.sideup.statusLabel)}
                  </div>
                </div>
              </CardHeader>
              <CardContent className="space-y-4 pt-4">
                {/* Product Info */}
                <div className="flex items-start gap-4">
                  {order.product.image && (
                    <img 
                      src={order.product.image} 
                      alt={order.product.name}
                      className="w-16 h-16 object-cover rounded-lg border"
                    />
                  )}
                  <div className="flex-1 grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div>
                      <p className="text-sm text-muted-foreground">{t('Product')}</p>
                      <p className="font-semibold">{order.product.name}</p>
                      <p className="text-sm text-muted-foreground">{t('Qty')}: {order.quantity}</p>
                    </div>
                    <div>
                      <p className="text-sm text-muted-foreground">{t('Reseller Price')}</p>
                      <p className="font-semibold">
                        {formatCurrency(order.reseller_price)} {order.reseller_currency}
                      </p>
                    </div>
                    <div>
                      <p className="text-sm text-muted-foreground">{t('Wholesale Price')}</p>
                      <p className="font-semibold">
                        {formatCurrency(order.supplier_price)} {order.supplier_currency}
                      </p>
                    </div>
                    <div>
                      <p className="text-sm text-muted-foreground">{t('Profit Coins')}</p>
                      <p className="font-semibold text-green-600">{order.profit_coins} {t('Coins')}</p>
                    </div>
                  </div>
                </div>

                {/* Customer Information */}
                <div className="pt-4 border-t">
                  <div className="flex items-center gap-2 mb-2">
                    <MapPin className="h-4 w-4 text-muted-foreground" />
                    <p className="text-sm font-medium">{t('Customer Delivery Address')}</p>
                  </div>
                  <div className="grid grid-cols-1 md:grid-cols-3 gap-3 text-sm bg-muted/30 p-3 rounded-lg">
                    <div>
                      <span className="text-muted-foreground">{t('Name')}: </span>
                      <span className="font-medium">{order.delivery_address.name || order.customer.name}</span>
                    </div>
                    <div>
                      <span className="text-muted-foreground">{t('Phone')}: </span>
                      <span className="font-medium">{order.delivery_address.phone || order.customer.phone}</span>
                    </div>
                    <div>
                      <span className="text-muted-foreground">{t('Address')}: </span>
                      <span className="font-medium">{order.delivery_address.address || order.customer.address}</span>
                    </div>
                    {order.delivery_address.city && (
                      <div>
                        <span className="text-muted-foreground">{t('City')}: </span>
                        <span className="font-medium">{order.delivery_address.city}</span>
                      </div>
                    )}
                    {order.delivery_address.state && (
                      <div>
                        <span className="text-muted-foreground">{t('State')}: </span>
                        <span className="font-medium">{order.delivery_address.state}</span>
                      </div>
                    )}
                    {order.delivery_address.country && typeof order.delivery_address.country === 'string' && (
                      <div>
                        <span className="text-muted-foreground">{t('Country')}: </span>
                        <span className="font-medium">{order.delivery_address.country}</span>
                      </div>
                    )}
                  </div>
                </div>

                {/* SideUp Tracking Information */}
                {order.sideup.isSynced && (
                  <div className="pt-4 border-t">
                    <div className="flex items-center gap-2 mb-2">
                      <Truck className="h-4 w-4 text-blue-600" />
                      <p className="text-sm font-medium text-blue-800">{t('SideUp Shipment Details')}</p>
                    </div>
                    <div className="bg-blue-50 p-3 rounded-lg">
                      <div className="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                        <div>
                          <span className="text-blue-600">{t('Shipment Code')}: </span>
                          <span className="font-semibold text-blue-800">{order.sideup.shipmentCode}</span>
                        </div>
                        {order.sideup.trackingCode && order.sideup.trackingCode !== order.sideup.shipmentCode && (
                          <div>
                            <span className="text-blue-600">{t('Tracking Code')}: </span>
                            <span className="font-semibold text-blue-800">{order.sideup.trackingCode}</span>
                          </div>
                        )}
                        {order.sideup.courier && (
                          <div>
                            <span className="text-blue-600">{t('Courier')}: </span>
                            <span className="font-semibold text-blue-800">{order.sideup.courier}</span>
                          </div>
                        )}
                        {order.sideup.syncedAt && (
                          <div>
                            <span className="text-blue-600">{t('Synced At')}: </span>
                            <span className="font-medium text-blue-800">{order.sideup.syncedAt}</span>
                          </div>
                        )}
                      </div>
                      <div className="flex items-center gap-2 mt-3 pt-3 border-t border-blue-200">
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={() => handleRefreshSideupStatus(order.id)}
                          disabled={refreshingStatus === order.id}
                          className="text-blue-600 border-blue-300 hover:bg-blue-100"
                        >
                          {refreshingStatus === order.id ? (
                            <Loader2 className="h-4 w-4 mr-1 animate-spin" />
                          ) : (
                            <RefreshCw className="h-4 w-4 mr-1" />
                          )}
                          {t('Refresh Status')}
                        </Button>
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={() => handleGetAwb(order.id)}
                          className="text-blue-600 border-blue-300 hover:bg-blue-100"
                        >
                          <FileText className="h-4 w-4 mr-1" />
                          {t('Print AWB')}
                        </Button>
                      </div>
                    </div>
                  </div>
                )}

                {/* Manual Tracking Number (if not using SideUp) */}
                {order.tracking_number && !order.sideup.isSynced && (
                  <div className="pt-2 border-t">
                    <div className="flex items-center gap-2">
                      <PackageSearch className="h-4 w-4 text-primary" />
                      <span className="text-sm text-muted-foreground">{t('Tracking Number')}: </span>
                      <span className="font-semibold">{order.tracking_number}</span>
                    </div>
                    {order.shipping_managed_at && (
                      <p className="text-xs text-muted-foreground mt-1">
                        {t('Shipping managed at')}: {order.shipping_managed_at}
                      </p>
                    )}
                  </div>
                )}

                {/* Rejection Reason */}
                {order.status === 'rejected' && order.rejection_reason && (
                  <div className="pt-2 border-t">
                    <div className="bg-destructive/10 p-3 rounded-md">
                      <p className="text-sm font-medium text-destructive mb-1">{t('Rejection Reason')}</p>
                      <p className="text-sm">{order.rejection_reason}</p>
                      {order.rejected_at && (
                        <p className="text-xs text-muted-foreground mt-1">
                          {t('Rejected at')}: {order.rejected_at}
                        </p>
                      )}
                    </div>
                  </div>
                )}

                {/* Action Buttons */}
                <div className="flex items-center gap-2 pt-4 border-t flex-wrap">
                  {order.status === 'pending_confirmation' && (
                    <>
                      <Button
                        onClick={() => handleConfirmOrder(order.id)}
                        size="sm"
                        className="bg-green-600 hover:bg-green-700"
                      >
                        <CheckCircle className="h-4 w-4 mr-2" />
                        {t('Confirm Order')}
                      </Button>
                      <Button
                        onClick={() => handleRejectOrder(order.id)}
                        size="sm"
                        variant="destructive"
                      >
                        <X className="h-4 w-4 mr-2" />
                        {t('Reject Order')}
                      </Button>
                    </>
                  )}
                  
                  {order.status === 'confirmed' && !order.sideup.isSynced && (
                    <>
                      {/* SideUp Shipping Button - Primary option when enabled */}
                      {sideupEnabled && order.sideup.canSync && (
                        <Button
                          onClick={() => handleOpenSideupDialog(order)}
                          size="sm"
                          className="bg-blue-600 hover:bg-blue-700"
                        >
                          <Send className="h-4 w-4 mr-2" />
                          {t('Ship with SideUp')}
                          {order.delivery_address.country_code && !['SA', 'SAU'].includes(order.delivery_address.country_code.toUpperCase()) && (
                            <Globe className="h-3 w-3 ml-1" />
                          )}
                        </Button>
                      )}
                      
                      {/* Manual Shipping Button - ONLY shown if SideUp is NOT enabled */}
                      {!sideupEnabled && (
                        <Button
                          onClick={() => handleManageShipping(order.id)}
                          size="sm"
                          variant="outline"
                        >
                          <Truck className="h-4 w-4 mr-2" />
                          {t('Manual Shipping')}
                        </Button>
                      )}
                    </>
                  )}
                  
                  {/* Manual Delivery Confirmation - ONLY if NOT synced with SideUp */}
                  {order.status === 'shipped' && !order.sideup.isSynced && (
                    <Button
                      onClick={() => handleConfirmDelivery(order.id)}
                      size="sm"
                      className="bg-green-600 hover:bg-green-700"
                    >
                      <CheckCircle className="h-4 w-4 mr-2" />
                      {t('Confirm Delivery')}
                    </Button>
                  )}

                  {/* SideUp synced orders - Show status message, NO manual confirmation */}
                  {order.sideup.isSynced && order.status !== 'delivered' && (
                    <div className="flex items-center gap-2 text-sm text-muted-foreground bg-blue-50 px-3 py-2 rounded-lg">
                      <Truck className="h-4 w-4 text-blue-600" />
                      <span>{t('Delivery will be confirmed automatically by the shipping company')}</span>
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>
          ))}
        </div>

        {orders.length === 0 && (
          <div className="text-center py-12">
            <Package className="h-12 w-12 mx-auto text-muted-foreground mb-4" />
            <p className="text-muted-foreground">{t('No dropshipping orders')}</p>
          </div>
        )}
      </div>

      {/* Reject Order Dialog */}
      <Dialog open={rejectDialogOpen} onOpenChange={setRejectDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('Reject Order')}</DialogTitle>
            <DialogDescription>
              {t('Please provide a reason for rejecting this order. This action cannot be undone.')}
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-4">
            <div>
              <Label htmlFor="rejection_reason">{t('Rejection Reason')}</Label>
              <Textarea
                id="rejection_reason"
                value={rejectionReason}
                onChange={(e) => setRejectionReason(e.target.value)}
                placeholder={t('Enter the reason for rejecting this order...')}
                rows={4}
                className="mt-1"
              />
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => {
              setRejectDialogOpen(false);
              setRejectionReason('');
            }}>
              {t('Cancel')}
            </Button>
            <Button variant="destructive" onClick={handleConfirmReject} disabled={!rejectionReason.trim()}>
              {t('Reject Order')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Manual Shipping Dialog */}
      <Dialog open={shippingDialogOpen} onOpenChange={setShippingDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('Manual Shipping')}</DialogTitle>
            <DialogDescription>
              {t('Add tracking number and confirm shipping for this order.')}
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-4">
            <div>
              <Label htmlFor="tracking_number">{t('Tracking Number')}</Label>
              <Input
                id="tracking_number"
                value={trackingNumber}
                onChange={(e) => setTrackingNumber(e.target.value)}
                placeholder={t('Enter tracking number...')}
                className="mt-1"
              />
            </div>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => {
              setShippingDialogOpen(false);
              setTrackingNumber('');
            }}>
              {t('Cancel')}
            </Button>
            <Button onClick={handleConfirmShipping} disabled={!trackingNumber.trim()}>
              <Truck className="h-4 w-4 mr-2" />
              {t('Confirm Shipping')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* SideUp Shipping Dialog */}
      <Dialog open={sideupDialogOpen} onOpenChange={setSideupDialogOpen}>
        <DialogContent className="sm:max-w-[550px]">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              {shippingType === 'international' ? (
                <Globe className="h-5 w-5 text-blue-600" />
              ) : (
                <Truck className="h-5 w-5 text-blue-600" />
              )}
              {t('Create SideUp Shipment')}
            </DialogTitle>
            <DialogDescription>
              {shippingType === 'international' 
                ? t('Create an international shipment for this order.')
                : t('Select the delivery zone, area, and courier to create a shipment with SideUp.')}
            </DialogDescription>
          </DialogHeader>
          
          {/* Pre-filled info banner */}
          {selectedOrder?.selected_courier_name && (
            <div className="bg-green-50 border border-green-200 rounded-lg p-3">
              <p className="text-sm text-green-800 font-medium">
                {t('Customer selected')}: {selectedOrder.selected_courier_name}
              </p>
              {selectedOrder.selected_shipping_price && (
                <p className="text-xs text-green-600">
                  {t('Price')}: {selectedOrder.selected_shipping_price}
                </p>
              )}
            </div>
          )}
          
          {/* Delivery address info */}
          {selectedOrder && (
            <div className="bg-muted/50 p-3 rounded-lg text-sm">
              <p className="font-medium mb-1">{t('Shipping to')}:</p>
              <p>{selectedOrder.delivery_address.name}</p>
              <p>{selectedOrder.delivery_address.address}</p>
              <p>{selectedOrder.delivery_address.city}{selectedOrder.delivery_address.country && typeof selectedOrder.delivery_address.country === 'string' ? `, ${selectedOrder.delivery_address.country}` : ''}</p>
            </div>
          )}
          
          <div className="space-y-4 py-2">
            {shippingType === 'domestic' ? (
              <>
                {/* Domestic: Zone Selection */}
                <div className="space-y-2">
                  <Label>{t('Delivery Zone')}</Label>
                  <Select value={selectedZone} onValueChange={handleZoneChange}>
                    <SelectTrigger>
                      <SelectValue placeholder={t('Select zone...')} />
                    </SelectTrigger>
                <SelectContent>
                  {zones.filter(zone => zone && zone.id).map((zone) => (
                    <SelectItem key={zone.id} value={zone.id.toString()}>
                      {zone.name_ar || zone.name || 'Unknown Zone'}
                    </SelectItem>
                  ))}
                </SelectContent>
                  </Select>
                </div>

                {/* Domestic: Area Selection */}
                <div className="space-y-2">
                  <Label>{t('Delivery Area')}</Label>
                  <Select 
                    value={selectedArea} 
                    onValueChange={handleAreaChange}
                    disabled={!selectedZone || areas.length === 0}
                  >
                    <SelectTrigger>
                      <SelectValue placeholder={t('Select area...')} />
                    </SelectTrigger>
                <SelectContent>
                  {areas.filter(area => area && area.id).map((area) => (
                    <SelectItem key={area.id} value={area.id.toString()}>
                      {area.name_ar || area.name || 'Unknown Area'}
                    </SelectItem>
                  ))}
                </SelectContent>
                  </Select>
                </div>

                {/* Domestic: Courier Selection */}
                <div className="space-y-2">
                  <Label>{t('Shipping Courier')}</Label>
                  <Select 
                    value={selectedCourier} 
                    onValueChange={setSelectedCourier}
                    disabled={!selectedArea || couriers.length === 0}
                  >
                    <SelectTrigger>
                      <SelectValue placeholder={t('Select courier...')} />
                    </SelectTrigger>
                <SelectContent>
                  {couriers.filter(courier => courier && courier.id).map((courier) => (
                    <SelectItem key={courier.id} value={courier.id.toString()}>
                      {courier.name || 'Unknown Courier'}
                    </SelectItem>
                  ))}
                </SelectContent>
                  </Select>
                </div>

                {couriers.length === 0 && selectedArea && (
                  <p className="text-sm text-yellow-600 bg-yellow-50 p-2 rounded">
                    {t('No couriers available for this area. Please select a different area.')}
                  </p>
                )}
              </>
            ) : (
              <>
                {/* International: Courier Selection */}
                <div className="space-y-2">
                  <Label>{t('Shipping Courier')} *</Label>
                  <Select value={intlCourier} onValueChange={setIntlCourier}>
                    <SelectTrigger className={intlCourier ? 'bg-green-50 border-green-300' : ''}>
                      <SelectValue placeholder={t('Select courier...')} />
                    </SelectTrigger>
                    <SelectContent>
                      {INTERNATIONAL_COURIERS.map((courier) => (
                        <SelectItem key={courier.id} value={courier.id}>
                          {courier.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>

                {/* International: Service Type */}
                <div className="space-y-2">
                  <Label>{t('Service Type')} *</Label>
                  <Select value={intlServiceType} onValueChange={setIntlServiceType}>
                    <SelectTrigger>
                      <SelectValue placeholder={t('Select service type...')} />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="express">{t('Express')}</SelectItem>
                      <SelectItem value="economy">{t('Economy')}</SelectItem>
                    </SelectContent>
                  </Select>
                </div>

                {/* International: Weight */}
                <div className="space-y-2">
                  <Label>{t('Weight (kg)')}</Label>
                  <Input 
                    type="number"
                    min="0.1"
                    step="0.1"
                    value={weight}
                    onChange={(e) => setWeight(e.target.value)}
                  />
                </div>
              </>
            )}
          </div>
          <DialogFooter>
            <Button 
              variant="outline" 
              onClick={() => {
                setSideupDialogOpen(false);
                setSelectedOrderId(null);
                setSelectedOrder(null);
              }}
            >
              {t('Cancel')}
            </Button>
            <Button 
              onClick={handleCreateSideupShipment}
              disabled={sideupLoading || (shippingType === 'domestic' ? (!selectedZone || !selectedArea || !selectedCourier) : !intlCourier)}
              className="bg-blue-600 hover:bg-blue-700"
            >
              {sideupLoading ? (
                <>
                  <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                  {t('Creating...')}
                </>
              ) : (
                <>
                  <Send className="h-4 w-4 mr-2" />
                  {t('Create Shipment')}
                </>
              )}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* AWB Preview Dialog */}
      <Dialog open={awbDialogOpen} onOpenChange={setAwbDialogOpen}>
        <DialogContent className="sm:max-w-[800px] max-h-[90vh]">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <FileText className="h-5 w-5" />
              {t('Airway Bill (AWB)')}
            </DialogTitle>
          </DialogHeader>
          <div className="overflow-auto max-h-[60vh] border rounded-lg p-4 bg-white">
            <div dangerouslySetInnerHTML={{ __html: awbHtml }} />
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setAwbDialogOpen(false)}>
              {t('Close')}
            </Button>
            <Button onClick={handlePrintAwb}>
              <FileText className="h-4 w-4 mr-2" />
              {t('Print AWB')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </PageTemplate>
  );
}
