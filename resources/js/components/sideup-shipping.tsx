import React, { useState, useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { toast } from '@/components/custom-toast';
import { 
  Truck, Package, MapPin, RefreshCw, Printer, XCircle, 
  CheckCircle, Clock, Globe, Home, Loader2, AlertCircle 
} from 'lucide-react';
import axios from 'axios';

// Available international couriers
const INTERNATIONAL_COURIERS = [
  { id: 'aramex', name: 'Aramex' },
  { id: 'fedex', name: 'FedEx' },
  { id: 'dhl', name: 'DHL' },
];

interface SideupShippingProps {
  orderId: number;
  orderNumber: string;
  sideup: {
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
  customerName: string;
  customerPhone: string;
  shippingAddress: string;
  shippingCity?: string;           // City name from order
  shippingState?: string;          // State name from order
  shippingCountry: string;         // Country name or code
  shippingCountryCode?: string;    // Country code (e.g., 'EG')
  shippingPostalCode?: string;     // Postal code
  paymentMethod: string;
  totalAmount: number;
  allowedCouriers?: string[];      // Merchant's allowed couriers
  // Pre-selected shipping from checkout
  selectedCourierId?: string | number;
  selectedCourierName?: string;
  selectedShippingPrice?: number;
}

interface Zone {
  id: number;
  name: string;
}

interface Area {
  id: number;
  name: string;
}

interface Courier {
  id: number;
  name: string;
  price?: number;
}

interface Country {
  code: string;
  name: string;
  // SideUp API returns these:
  country_code?: string;
  country_name?: string;
}

interface State {
  name: string;
  Code?: string;
}

interface City {
  name: string;
}

export default function SideupShipping({ 
  orderId, 
  orderNumber, 
  sideup, 
  customerName,
  customerPhone,
  shippingAddress,
  shippingCity = '',
  shippingState = '',
  shippingCountry,
  shippingCountryCode = '',
  shippingPostalCode = '',
  paymentMethod,
  totalAmount,
  allowedCouriers = [],
  selectedCourierId,
  selectedCourierName = '',
  selectedShippingPrice,
}: SideupShippingProps) {
  const { t } = useTranslation();
  const [loading, setLoading] = useState(false);
  
  // Debug: Log all props received from order
  console.log('=== SideUp Shipping Props ===', {
    orderId,
    orderNumber,
    shippingCity,
    shippingState,
    shippingCountry,
    shippingCountryCode,
    shippingPostalCode,
    selectedCourierId,
    selectedCourierName,
    selectedShippingPrice,
    paymentMethod,
    totalAmount,
    sideup, // Add sideup object to see canSync value
  });
  
  // Auto-detect if international based on country code (SA = domestic, others = international)
  const isInternationalOrder = shippingCountryCode ? !['SA', 'SAU'].includes(shippingCountryCode.toUpperCase()) : true;
  const [shipmentType, setShipmentType] = useState<'domestic' | 'international'>(isInternationalOrder ? 'international' : 'domestic');
  const [showCreateDialog, setShowCreateDialog] = useState(false);
  
  // Domestic shipping state
  const [zones, setZones] = useState<Zone[]>([]);
  const [areas, setAreas] = useState<Area[]>([]);
  const [couriers, setCouriers] = useState<Courier[]>([]);
  const [selectedZone, setSelectedZone] = useState<string>('');
  const [selectedArea, setSelectedArea] = useState<string>('');
  const [selectedCourier, setSelectedCourier] = useState<string>('');
  
  // Extract courier ID from courier name like "Aramex (Express)" -> "aramex"
  const extractCourierId = (courierName: string): string => {
    if (!courierName) return '';
    // Remove service type in parentheses and convert to lowercase
    const baseName = courierName.split('(')[0].trim().toLowerCase();
    // Map common names to IDs
    const courierMap: { [key: string]: string } = {
      'aramex': 'aramex',
      'dhl': 'dhl',
      'fedex': 'fedex',
      'ups': 'ups',
      'j&t': 'jt',
      'j&t express': 'jt',
      'imile': 'imile',
      'smsa': 'smsa',
    };
    return courierMap[baseName] || baseName;
  };
  
  // Extract service type from courier name like "Aramex (Express)" -> "express"
  const extractServiceType = (courierName: string): string => {
    if (!courierName) return 'express';
    const match = courierName.match(/\(([^)]+)\)/);
    return match ? match[1].toLowerCase() : 'express';
  };

  // International shipping state - Pre-fill from order data
  const [countries, setCountries] = useState<Country[]>([]);
  const [states, setStates] = useState<State[]>([]);
  const [cities, setCities] = useState<City[]>([]);
  const [selectedCountry, setSelectedCountry] = useState<string>(shippingCountryCode || '');
  const [selectedState, setSelectedState] = useState<string>(shippingState || '');
  const [selectedCity, setSelectedCity] = useState<string>(shippingCity || '');
  const [selectedIntlCourier, setSelectedIntlCourier] = useState<string>(extractCourierId(selectedCourierName || ''));
  const [selectedServiceType, setSelectedServiceType] = useState<string>(extractServiceType(selectedCourierName || ''));
  const [weight, setWeight] = useState<string>('1');
  const [postalCode, setPostalCode] = useState<string>(shippingPostalCode || '');
  
  // Common
  const [notes, setNotes] = useState<string>('');
  const [currentStatus, setCurrentStatus] = useState(sideup);

  // Pre-fill notification
  const hasPrefilledData = !!(shippingCountryCode && shippingCity);
  
  // Debug: Log calculated values
  console.log('=== SideUp Calculated Values ===', {
    isInternationalOrder,
    shipmentType,
    hasPrefilledData,
    extractedCourierId: extractCourierId(selectedCourierName || ''),
    extractedServiceType: extractServiceType(selectedCourierName || ''),
    selectedCountry,
    selectedCity,
    selectedIntlCourier,
    selectedServiceType,
  });
  
  // Load domestic zones on mount
  useEffect(() => {
    if (shipmentType === 'domestic') {
      loadZones();
    } else {
      loadCountries();
    }
  }, [shipmentType]);

  // Load areas when zone changes
  useEffect(() => {
    if (selectedZone) {
      loadAreas(selectedZone);
    }
  }, [selectedZone]);

  // Load couriers when area changes
  useEffect(() => {
    if (selectedArea) {
      loadCouriers(selectedArea);
    }
  }, [selectedArea]);

  // Load states when country changes
  useEffect(() => {
    if (selectedCountry) {
      loadStates(selectedCountry);
    }
  }, [selectedCountry]);

  // Load cities when state changes
  useEffect(() => {
    if (selectedCountry && selectedState) {
      loadCities(selectedState, selectedCountry);
    }
  }, [selectedState, selectedCountry]);

  const loadZones = async () => {
    try {
      const response = await axios.get('/api/locations/sideup/domestic/zones');
      if (response.data.success) {
        setZones(response.data.zones || []);
      }
    } catch (error) {
      console.error('Failed to load zones', error);
    }
  };

  const loadAreas = async (zoneId: string) => {
    try {
      const response = await axios.get(`/api/locations/sideup/domestic/zones/${zoneId}/areas`);
      if (response.data.success) {
        setAreas(response.data.areas || []);
      }
    } catch (error) {
      console.error('Failed to load areas', error);
    }
  };

  const loadCouriers = async (areaId: string) => {
    try {
      const response = await axios.get(`/api/locations/sideup/domestic/areas/${areaId}/couriers`);
      if (response.data.success) {
        let availableCouriers = response.data.couriers || [];
        
        // Filter couriers based on merchant's allowed couriers
        if (allowedCouriers && allowedCouriers.length > 0) {
          availableCouriers = availableCouriers.filter((courier: Courier) => {
            const courierName = courier.name.toLowerCase();
            return allowedCouriers.some(allowed => 
              courierName.includes(allowed.toLowerCase()) || 
              allowed.toLowerCase().includes(courierName)
            );
          });
        }
        
        setCouriers(availableCouriers);
      }
    } catch (error) {
      console.error('Failed to load couriers', error);
    }
  };

  // Get filtered international couriers
  const getFilteredIntlCouriers = () => {
    if (!allowedCouriers || allowedCouriers.length === 0) {
      return INTERNATIONAL_COURIERS;
    }
    return INTERNATIONAL_COURIERS.filter(courier => 
      allowedCouriers.some(allowed => 
        courier.id.toLowerCase() === allowed.toLowerCase() ||
        courier.name.toLowerCase().includes(allowed.toLowerCase())
      )
    );
  };

  const loadCountries = async () => {
    try {
      const response = await axios.get('/api/locations/sideup/countries');
      console.log('Countries loaded:', response.data);
      if (response.data.success) {
        // Transform countries to normalized format (SideUp uses country_code/country_name)
        const loadedCountries = (response.data.countries || []).map((c: any) => ({
          code: c.country_code || c.code,
          name: c.country_name || c.name,
        }));
        console.log('Transformed countries:', loadedCountries.slice(0, 5));
        setCountries(loadedCountries);
        
        // If we have a pre-filled country, try to find a matching one
        if (selectedCountry && loadedCountries.length > 0) {
          const matchingCountry = loadedCountries.find((c: Country) => 
            c.code?.toUpperCase() === selectedCountry.toUpperCase() ||
            c.name?.toLowerCase().includes(selectedCountry.toLowerCase())
          );
          if (matchingCountry) {
            console.log('Found matching country:', matchingCountry);
            setSelectedCountry(matchingCountry.code);
          }
        }
      }
    } catch (error) {
      console.error('Failed to load countries', error);
    }
  };

  const loadStates = async (countryCode: string) => {
    try {
      const response = await axios.get(`/api/locations/sideup/states/${countryCode}`);
      if (response.data.success) {
        setStates(response.data.states || []);
      }
    } catch (error) {
      console.error('Failed to load states', error);
    }
  };

  const loadCities = async (stateName: string, countryCode: string) => {
    try {
      const stateParam = stateName || 'null';
      const response = await axios.get(`/api/locations/sideup/cities/${stateParam}/${countryCode}`);
      if (response.data.success) {
        setCities(response.data.cities || []);
      }
    } catch (error) {
      console.error('Failed to load cities', error);
    }
  };

  const createDomesticShipment = async () => {
    if (!selectedZone || !selectedArea) {
      toast.error(t('Please select zone and area'));
      return;
    }

    setLoading(true);
    try {
      const response = await axios.post(`/api/sideup/orders/${orderId}/domestic`, {
        zone_id: parseInt(selectedZone),
        city_id: parseInt(selectedZone), // Using zone as city for now
        area_id: parseInt(selectedArea),
        courier_id: selectedCourier ? parseInt(selectedCourier) : null,
        notes: notes,
      });

      if (response.data.success) {
        toast.success(t('Shipment created successfully'));
        setCurrentStatus({
          ...currentStatus,
          isSynced: true,
          canSync: false,
          shipmentCode: response.data.data.shipment_code,
          trackingCode: response.data.data.tracking_code,
          status: response.data.data.status,
          statusLabel: 'To Be Assigned',
          orderId: response.data.data.sideup_order_id,
        });
        setShowCreateDialog(false);
      } else {
        toast.error(response.data.message || t('Failed to create shipment'));
      }
    } catch (error: any) {
      toast.error(error.response?.data?.message || t('Failed to create shipment'));
    } finally {
      setLoading(false);
    }
  };

  const createInternationalShipment = async () => {
    if (!selectedCountry || !selectedCity || !selectedIntlCourier || !selectedServiceType) {
      toast.error(t('Please fill all required fields'));
      return;
    }

    setLoading(true);
    try {
      const response = await axios.post(`/api/sideup/orders/${orderId}/international`, {
        country_code: selectedCountry,
        state_name: selectedState || null,
        city_name: selectedCity,
        postal_code: postalCode || null,
        courier: selectedIntlCourier,
        service_type: selectedServiceType,
        weight: parseFloat(weight) || 1,
        notes: notes,
      });

      if (response.data.success) {
        toast.success(t('International shipment created successfully'));
        setCurrentStatus({
          ...currentStatus,
          isSynced: true,
          canSync: false,
          isInternational: true,
          shipmentCode: response.data.data.shipment_code,
          trackingCode: response.data.data.tracking_code,
          status: response.data.data.status,
          statusLabel: 'To Be Assigned',
          orderId: response.data.data.sideup_order_id,
          courier: selectedIntlCourier,
        });
        setShowCreateDialog(false);
      } else {
        toast.error(response.data.message || t('Failed to create shipment'));
      }
    } catch (error: any) {
      toast.error(error.response?.data?.message || t('Failed to create shipment'));
    } finally {
      setLoading(false);
    }
  };

  const refreshStatus = async () => {
    setLoading(true);
    try {
      const response = await axios.get(`/api/sideup/orders/${orderId}/status`);
      if (response.data.success) {
        setCurrentStatus({
          ...currentStatus,
          status: response.data.data.status,
          statusLabel: response.data.data.status_label,
        });
        toast.success(t('Status updated'));
      }
    } catch (error: any) {
      toast.error(error.response?.data?.message || t('Failed to refresh status'));
    } finally {
      setLoading(false);
    }
  };

  const cancelShipment = async () => {
    if (!confirm(t('Are you sure you want to cancel this shipment?'))) {
      return;
    }

    setLoading(true);
    try {
      const response = await axios.post(`/api/sideup/orders/${orderId}/cancel`);
      if (response.data.success) {
        toast.success(t('Shipment cancelled successfully'));
        setCurrentStatus({
          ...currentStatus,
          status: 'cancelled',
          statusLabel: 'Cancelled',
          canCancel: false,
        });
      } else {
        toast.error(response.data.message || t('Failed to cancel shipment'));
      }
    } catch (error: any) {
      toast.error(error.response?.data?.message || t('Failed to cancel shipment'));
    } finally {
      setLoading(false);
    }
  };

  const printAwb = async () => {
    try {
      const response = await axios.get(`/api/sideup/orders/${orderId}/awb`);
      if (response.data.success && response.data.data.html) {
        const printWindow = window.open('', '_blank');
        if (printWindow) {
          printWindow.document.write(response.data.data.html);
          printWindow.document.close();
          printWindow.print();
        }
      } else {
        toast.error(t('Failed to load AWB'));
      }
    } catch (error: any) {
      toast.error(error.response?.data?.message || t('Failed to print AWB'));
    }
  };

  const getStatusBadgeVariant = (status: string | null) => {
    switch (status) {
      case 'delivered':
        return 'default';
      case 'cancelled':
      case 'returned':
        return 'destructive';
      case 'in_transit':
      case 'out_for_delivery':
      case 'picked_up':
        return 'secondary';
      default:
        return 'outline';
    }
  };

  const getStatusIcon = (status: string | null) => {
    switch (status) {
      case 'delivered':
        return <CheckCircle className="h-4 w-4 text-green-500" />;
      case 'cancelled':
      case 'returned':
        return <XCircle className="h-4 w-4 text-red-500" />;
      case 'in_transit':
      case 'out_for_delivery':
        return <Truck className="h-4 w-4 text-blue-500" />;
      default:
        return <Clock className="h-4 w-4 text-yellow-500" />;
    }
  };

  return (
    <Card>
      <CardHeader>
        <div className="flex items-center justify-between">
          <div className="flex items-center space-x-2">
            <Truck className="h-5 w-5" />
            <CardTitle>{t('SideUp Shipping')}</CardTitle>
          </div>
          {currentStatus.isSynced && (
            <Badge variant={currentStatus.isInternational ? 'secondary' : 'outline'}>
              {currentStatus.isInternational ? (
                <><Globe className="h-3 w-3 mr-1" /> {t('International')}</>
              ) : (
                <><Home className="h-3 w-3 mr-1" /> {t('Domestic')}</>
              )}
            </Badge>
          )}
        </div>
        <CardDescription>
          {currentStatus.isSynced 
            ? t('Manage your SideUp shipment for this order')
            : t('Create a SideUp shipment for this order')
          }
        </CardDescription>
      </CardHeader>
      <CardContent className="space-y-4">
        {currentStatus.isSynced ? (
          // Show shipment details
          <>
            <div className="grid grid-cols-2 gap-4">
              <div>
                <Label className="text-muted-foreground">{t('Shipment Code')}</Label>
                <p className="font-mono font-medium">{currentStatus.shipmentCode}</p>
              </div>
              <div>
                <Label className="text-muted-foreground">{t('Tracking Code')}</Label>
                <p className="font-mono font-medium">{currentStatus.trackingCode}</p>
              </div>
              <div>
                <Label className="text-muted-foreground">{t('Status')}</Label>
                <div className="flex items-center gap-2">
                  {getStatusIcon(currentStatus.status)}
                  <Badge variant={getStatusBadgeVariant(currentStatus.status)}>
                    {currentStatus.statusLabel}
                  </Badge>
                </div>
              </div>
              <div>
                <Label className="text-muted-foreground">{t('Courier')}</Label>
                <p className="font-medium">{currentStatus.courier || '-'}</p>
              </div>
              {currentStatus.syncedAt && (
                <div className="col-span-2">
                  <Label className="text-muted-foreground">{t('Synced At')}</Label>
                  <p className="text-sm">{currentStatus.syncedAt}</p>
                </div>
              )}
            </div>

            <div className="flex flex-wrap gap-2 pt-4 border-t">
              <Button 
                variant="outline" 
                size="sm" 
                onClick={refreshStatus}
                disabled={loading}
              >
                {loading ? <Loader2 className="h-4 w-4 animate-spin mr-2" /> : <RefreshCw className="h-4 w-4 mr-2" />}
                {t('Refresh Status')}
              </Button>
              
              <Button 
                variant="outline" 
                size="sm" 
                onClick={printAwb}
              >
                <Printer className="h-4 w-4 mr-2" />
                {t('Print AWB')}
              </Button>
              
              {currentStatus.canCancel && (
                <Button 
                  variant="destructive" 
                  size="sm" 
                  onClick={cancelShipment}
                  disabled={loading}
                >
                  <XCircle className="h-4 w-4 mr-2" />
                  {t('Cancel Shipment')}
                </Button>
              )}
            </div>
          </>
        ) : currentStatus.canSync ? (
          // Show create shipment button
          <div className="text-center py-6">
            <Package className="h-12 w-12 mx-auto text-muted-foreground mb-4" />
            <p className="text-muted-foreground mb-4">
              {t('This order is ready for shipping. Create a SideUp shipment to track delivery.')}
            </p>
            
            <Dialog open={showCreateDialog} onOpenChange={setShowCreateDialog}>
              <DialogTrigger asChild>
                <Button>
                  <Truck className="h-4 w-4 mr-2" />
                  {t('Create Shipment')}
                </Button>
              </DialogTrigger>
              <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                  <DialogTitle>{t('Create SideUp Shipment')}</DialogTitle>
                  <DialogDescription>
                    {t('Order')}: {orderNumber}
                  </DialogDescription>
                </DialogHeader>

                {/* Pre-filled data notification */}
                {hasPrefilledData && (
                  <div className="bg-green-50 border border-green-200 rounded-lg p-3 flex items-start gap-2">
                    <CheckCircle className="h-5 w-5 text-green-600 mt-0.5 flex-shrink-0" />
                    <div>
                      <p className="text-sm font-medium text-green-800">
                        {t('Shipping details pre-filled from order')}
                      </p>
                      <p className="text-xs text-green-600 mt-1">
                        {shippingCity && <span>{t('City')}: {shippingCity}</span>}
                        {selectedCourierName && <span> • {t('Courier')}: {selectedCourierName}</span>}
                        {selectedShippingPrice && <span> • {t('Price')}: {selectedShippingPrice}</span>}
                      </p>
                    </div>
                  </div>
                )}

                <Tabs value={shipmentType} onValueChange={(v) => setShipmentType(v as 'domestic' | 'international')}>
                  <TabsList className="grid w-full grid-cols-2">
                    <TabsTrigger value="domestic">
                      <Home className="h-4 w-4 mr-2" />
                      {t('Domestic')}
                    </TabsTrigger>
                    <TabsTrigger value="international">
                      <Globe className="h-4 w-4 mr-2" />
                      {t('International')}
                    </TabsTrigger>
                  </TabsList>

                  <TabsContent value="domestic" className="space-y-4 mt-4">
                    {/* Zone Selection */}
                    <div className="grid gap-2">
                      <Label>{t('Zone')} *</Label>
                      <Select value={selectedZone} onValueChange={setSelectedZone}>
                        <SelectTrigger>
                          <SelectValue placeholder={t('Select zone')} />
                        </SelectTrigger>
                        <SelectContent>
                          {zones.map((zone) => (
                            <SelectItem key={zone.id} value={zone.id.toString()}>
                              {zone.name}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>

                    {/* Area Selection */}
                    <div className="grid gap-2">
                      <Label>{t('Area')} *</Label>
                      <Select 
                        value={selectedArea} 
                        onValueChange={setSelectedArea}
                        disabled={!selectedZone}
                      >
                        <SelectTrigger>
                          <SelectValue placeholder={t('Select area')} />
                        </SelectTrigger>
                        <SelectContent>
                          {areas.map((area) => (
                            <SelectItem key={area.id} value={area.id.toString()}>
                              {area.name}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>

                    {/* Courier Selection */}
                    <div className="grid gap-2">
                      <Label>{t('Courier')} ({t('Optional')})</Label>
                      <Select 
                        value={selectedCourier} 
                        onValueChange={setSelectedCourier}
                        disabled={!selectedArea}
                      >
                        <SelectTrigger>
                          <SelectValue placeholder={t('Auto-select best courier')} />
                        </SelectTrigger>
                        <SelectContent>
                          {couriers.map((courier) => (
                            <SelectItem key={courier.id} value={courier.id.toString()}>
                              {courier.name} {courier.price && `- ${courier.price} EGP`}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                    </div>
                  </TabsContent>

                  <TabsContent value="international" className="space-y-4 mt-4">
                    {/* Country Selection */}
                    <div className="grid gap-2">
                      <Label>{t('Country')} *</Label>
                      {countries.length > 0 ? (
                        <Select value={selectedCountry} onValueChange={setSelectedCountry}>
                          <SelectTrigger>
                            <SelectValue placeholder={t('Select country')} />
                          </SelectTrigger>
                          <SelectContent>
                            {countries.map((country) => (
                              <SelectItem key={country.code} value={country.code}>
                                {country.name}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      ) : (
                        <Input 
                          value={selectedCountry || shippingCountry}
                          onChange={(e) => setSelectedCountry(e.target.value)}
                          placeholder={t('Country code (e.g., EG)')}
                          className={selectedCountry ? 'bg-green-50 border-green-300' : ''}
                        />
                      )}
                      {selectedCountry && countries.length === 0 && (
                        <p className="text-xs text-green-600">✓ {t('Pre-filled')}: {selectedCountry}</p>
                      )}
                    </div>

                    {/* State Selection */}
                    {states.length > 0 && (
                      <div className="grid gap-2">
                        <Label>{t('State/Province')}</Label>
                        <Select value={selectedState} onValueChange={setSelectedState}>
                          <SelectTrigger>
                            <SelectValue placeholder={t('Select state')} />
                          </SelectTrigger>
                          <SelectContent>
                            {states.map((state, idx) => (
                              <SelectItem key={idx} value={state.name}>
                                {state.name}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      </div>
                    )}

                    {/* City Selection */}
                    <div className="grid gap-2">
                      <Label>{t('City')} *</Label>
                      {cities.length > 0 ? (
                        <Select 
                          value={selectedCity} 
                          onValueChange={setSelectedCity}
                          disabled={!selectedCountry}
                        >
                          <SelectTrigger>
                            <SelectValue placeholder={t('Select city')} />
                          </SelectTrigger>
                          <SelectContent>
                            {cities.map((city, idx) => (
                              <SelectItem key={idx} value={city.name}>
                                {city.name}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      ) : (
                        <Input 
                          value={selectedCity}
                          onChange={(e) => setSelectedCity(e.target.value)}
                          placeholder={t('Enter city name')}
                          className={selectedCity ? 'bg-green-50 border-green-300' : ''}
                        />
                      )}
                      {selectedCity && cities.length === 0 && (
                        <p className="text-xs text-green-600">✓ {t('Pre-filled')}: {selectedCity}</p>
                      )}
                    </div>

                    {/* Postal Code */}
                    <div className="grid gap-2">
                      <Label>{t('Postal Code')}</Label>
                      <Input 
                        value={postalCode}
                        onChange={(e) => setPostalCode(e.target.value)}
                        placeholder={t('Enter postal code')}
                      />
                    </div>

                    {/* Courier Selection */}
                    <div className="grid gap-2">
                      <Label>{t('Courier')} *</Label>
                      <Select value={selectedIntlCourier} onValueChange={setSelectedIntlCourier}>
                        <SelectTrigger className={selectedIntlCourier ? 'bg-green-50 border-green-300' : ''}>
                          <SelectValue placeholder={t('Select courier')} />
                        </SelectTrigger>
                        <SelectContent>
                          {getFilteredIntlCouriers().map(courier => (
                            <SelectItem key={courier.id} value={courier.id}>
                              {courier.name}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                      {selectedIntlCourier && (
                        <p className="text-xs text-green-600">✓ {t('Pre-filled')}: {selectedIntlCourier}</p>
                      )}
                      {allowedCouriers && allowedCouriers.length > 0 && (
                        <p className="text-xs text-muted-foreground">
                          {t('Showing couriers selected by store admin')}
                        </p>
                      )}
                    </div>

                    {/* Service Type */}
                    <div className="grid gap-2">
                      <Label>{t('Service Type')} *</Label>
                      <Select value={selectedServiceType.toLowerCase()} onValueChange={setSelectedServiceType}>
                        <SelectTrigger className={selectedServiceType ? 'bg-green-50 border-green-300' : ''}>
                          <SelectValue placeholder={t('Select service type')} />
                        </SelectTrigger>
                        <SelectContent>
                          <SelectItem value="express">{t('Express')}</SelectItem>
                          <SelectItem value="economy">{t('Economy')}</SelectItem>
                        </SelectContent>
                      </Select>
                      {selectedServiceType && (
                        <p className="text-xs text-green-600">✓ {t('Pre-filled')}: {selectedServiceType}</p>
                      )}
                    </div>

                    {/* Weight */}
                    <div className="grid gap-2">
                      <Label>{t('Weight (kg)')}</Label>
                      <Input 
                        type="number"
                        min="0.1"
                        step="0.1"
                        value={weight}
                        onChange={(e) => setWeight(e.target.value)}
                      />
                    </div>
                  </TabsContent>
                </Tabs>

                {/* Notes */}
                <div className="grid gap-2 mt-4">
                  <Label>{t('Delivery Notes')}</Label>
                  <Textarea 
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                    placeholder={t('Any special delivery instructions...')}
                    rows={3}
                  />
                </div>

                {/* Order Summary */}
                <div className="bg-muted p-3 rounded-lg mt-4">
                  <h4 className="font-medium mb-2">{t('Shipment Details')}</h4>
                  <div className="text-sm space-y-1">
                    <p><span className="text-muted-foreground">{t('Recipient')}:</span> {customerName}</p>
                    <p><span className="text-muted-foreground">{t('Phone')}:</span> {customerPhone}</p>
                    <p><span className="text-muted-foreground">{t('Address')}:</span> {shippingAddress}</p>
                    <p><span className="text-muted-foreground">{t('COD Amount')}:</span> {paymentMethod === 'cod' ? `${totalAmount} EGP` : t('Prepaid')}</p>
                  </div>
                </div>

                <DialogFooter className="mt-4">
                  <Button variant="outline" onClick={() => setShowCreateDialog(false)}>
                    {t('Cancel')}
                  </Button>
                  <Button 
                    onClick={shipmentType === 'domestic' ? createDomesticShipment : createInternationalShipment}
                    disabled={loading}
                  >
                    {loading && <Loader2 className="h-4 w-4 animate-spin mr-2" />}
                    {t('Create Shipment')}
                  </Button>
                </DialogFooter>
              </DialogContent>
            </Dialog>
          </div>
        ) : (
          // Order not ready for shipping
          <div className="text-center py-6">
            <AlertCircle className="h-12 w-12 mx-auto text-yellow-500 mb-4" />
            <p className="text-muted-foreground">
              {t('This order cannot be shipped yet. Please ensure payment is completed first.')}
            </p>
          </div>
        )}
      </CardContent>
    </Card>
  );
}
