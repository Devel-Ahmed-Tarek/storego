import React, { useState, useCallback } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Save, Truck, CheckCircle, Loader2 } from 'lucide-react';
import { SettingsSection } from '@/components/settings-section';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import { toast } from '@/components/custom-toast';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
// Checkbox replaced with native to avoid Radix UI infinite loop bug
// import { Checkbox } from '@/components/ui/checkbox';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
// Switch replaced with native checkbox to avoid infinite loop issues
// import { Switch } from '@/components/ui/switch';
import axios from 'axios';

// Default couriers list - will be updated from API
const DEFAULT_COURIERS = [
  { id: 'aramex', name: 'Aramex', logo: '🟠' },
  { id: 'dhl', name: 'DHL', logo: '🟡' },
  { id: 'ups', name: 'UPS', logo: '🟤' },
  { id: 'fedex', name: 'FedEx', logo: '🟣' },
  { id: 'jt', name: 'J&T Express', logo: '🔴' },
  { id: 'imile', name: 'iMile', logo: '🔵' },
  { id: 'smsa', name: 'SMSA', logo: '🟢' },
];

// Courier logos mapping
const COURIER_LOGOS: Record<string, string> = {
  'aramex': '🟠',
  'dhl': '🟡',
  'ups': '🟤',
  'fedex': '🟣',
  'jt': '🔴',
  'j&t': '🔴',
  'imile': '🔵',
  'smsa': '🟢',
  'default': '📦'
};

interface SideupSettingsProps {
  settings?: Record<string, string>;
  storeSettings?: {
    enable_sideup_shipping?: boolean;
    sideup_allowed_couriers?: string[];
    sideup_default_zone?: number;
    sideup_default_pickup_location?: number;
  };
}

export default function SideupSettings({ settings = {}, storeSettings = {} }: SideupSettingsProps) {
  const { t } = useTranslation();
  const pageProps = usePage().props as any;
  const auth = pageProps.auth || {};
  
  // Check if user is a merchant (has a store) - not superadmin
  const isMerchant = auth.user?.type === 'company';
  const hasMerchantSettings = storeSettings && Object.keys(storeSettings).length > 0 && storeSettings.enable_sideup_shipping !== undefined;
  
  // Default settings
  const defaultSettings = {
    sideupBaseUrl: '',
    sideupPricingServiceUrl: '',
    sideupTenant: 'eg',
    sideupUsername: '',
    sideupPassword: '',
  };
  
  // Get initial data from props or pageProps (only on first render)
  const initialSettingsData = settings && Object.keys(settings).length > 0 
    ? settings 
    : (pageProps.settings || {});
    
  const initialStoreData = storeSettings && Object.keys(storeSettings).length > 0
    ? storeSettings
    : (pageProps.storeSettings || {});
  
  // Initialize state with merged settings (only computed once)
  const [sideupSettings, setSideupSettings] = useState({
    sideupBaseUrl: initialSettingsData.sideupBaseUrl || defaultSettings.sideupBaseUrl,
    sideupPricingServiceUrl: initialSettingsData.sideupPricingServiceUrl || defaultSettings.sideupPricingServiceUrl,
    sideupTenant: initialSettingsData.sideupTenant || defaultSettings.sideupTenant,
    sideupUsername: initialSettingsData.sideupUsername || defaultSettings.sideupUsername,
    sideupPassword: initialSettingsData.sideupPassword || defaultSettings.sideupPassword,
  });

  // Courier selection state - simple initialization
  const [enableSideup, setEnableSideup] = useState<boolean>(
    Boolean(initialStoreData?.enable_sideup_shipping)
  );
  const [selectedCouriers, setSelectedCouriers] = useState<string[]>(
    Array.isArray(initialStoreData?.sideup_allowed_couriers) 
      ? initialStoreData.sideup_allowed_couriers 
      : []
  );
  const [testingConnection, setTestingConnection] = useState(false);
  const [connectionStatus, setConnectionStatus] = useState<'idle' | 'success' | 'error'>('idle');
  
  // Available couriers from API
  const [availableCouriers, setAvailableCouriers] = useState(DEFAULT_COURIERS);
  const [loadingCouriers, setLoadingCouriers] = useState(false);

  // Handle form changes
  const handleSettingsChange = (field: string, value: string) => {
    setSideupSettings(prev => ({
      ...prev,
      [field]: value
    }));
  };

  // Toggle courier selection
  const toggleCourier = useCallback((courierId: string) => {
    setSelectedCouriers(prev => {
      if (prev.includes(courierId)) {
        return prev.filter(id => id !== courierId);
      } else {
        return [...prev, courierId];
      }
    });
  }, []);

  // Select/Deselect all couriers
  const toggleAllCouriers = useCallback(() => {
    setSelectedCouriers(prev => {
      if (prev.length === availableCouriers.length) {
        return [];
      } else {
        return availableCouriers.map(c => c.id);
      }
    });
  }, [availableCouriers]);

  // Test connection
  const testConnection = async () => {
    setTestingConnection(true);
    setConnectionStatus('idle');
    
    try {
      const response = await axios.get('/api/sideup/orders/test-connection');
      if (response.data.success) {
        setConnectionStatus('success');
        toast.success(t('Connection successful!'));
      } else {
        setConnectionStatus('error');
        toast.error(response.data.error || t('Connection failed'));
      }
    } catch (error: any) {
      setConnectionStatus('error');
      toast.error(error.response?.data?.message || t('Connection failed'));
    } finally {
      setTestingConnection(false);
    }
  };

  // Load available couriers from SideUp API
  const loadAvailableCouriers = async () => {
    setLoadingCouriers(true);
    try {
      // Fetch couriers by doing a sample price calculation
      const response = await axios.get('/api/sideup/couriers/available');
      if (response.data.success && response.data.couriers) {
        const couriers = response.data.couriers.map((courier: any) => ({
          id: courier.id || courier.name?.toLowerCase().replace(/\s+/g, '-'),
          name: courier.name || courier.courier_name,
          logo: COURIER_LOGOS[courier.name?.toLowerCase()] || COURIER_LOGOS['default']
        }));
        setAvailableCouriers(couriers.length > 0 ? couriers : DEFAULT_COURIERS);
        toast.success(t('Couriers loaded successfully!'));
      } else {
        toast.error(t('Failed to load couriers'));
      }
    } catch (error: any) {
      console.error('Failed to load couriers:', error);
      toast.error(error.response?.data?.message || t('Failed to load couriers'));
    } finally {
      setLoadingCouriers(false);
    }
  };

  // Handle form submission
  const submitSideupSettings = (e: React.FormEvent) => {
    e.preventDefault();
    
    const payload = {
      ...sideupSettings,
      enable_sideup_shipping: enableSideup,
      sideup_allowed_couriers: selectedCouriers.length > 0 ? selectedCouriers : null,
    };
    
    console.log('Submitting SideUp settings:', payload);
    
    router.post(route('settings.sideup.update'), payload, {
      preserveScroll: true,
      onSuccess: () => {
        console.log('Settings saved successfully');
        toast.success(t('Sideup settings updated successfully.'));
      },
      onError: (errors) => {
        console.error('Settings save error:', errors);
        const errorMessage = errors.error || Object.values(errors).join(', ') || t('Failed to update Sideup settings');
        toast.error(errorMessage);
      }
    });
  };

  return (
    <SettingsSection
      title={t("Sideup Shipping Settings")}
      description={t("Configure Sideup API integration for international and domestic shipping")}
      action={
        <Button type="submit" form="sideup-settings-form" size="sm">
          <Save className="h-4 w-4 mr-2" />
          {t("Save Changes")}
        </Button>
      }
    >
      <form id="sideup-settings-form" onSubmit={submitSideupSettings} className="space-y-6">
        
        {/* ========== SUPERADMIN VIEW ========== */}
        {!isMerchant && (
          <>
            {/* API Configuration - Only for Superadmin */}
            <Card>
              <CardHeader>
                <CardTitle className="text-lg">{t("API Configuration")}</CardTitle>
                <CardDescription>
                  {t("Enter your SideUp API credentials - these will be used for all merchants")}
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div className="grid gap-2">
                    <Label htmlFor="sideupBaseUrl">{t("Sideup Base URL")}</Label>
                    <Input
                      id="sideupBaseUrl"
                      value={sideupSettings.sideupBaseUrl}
                      onChange={(e) => handleSettingsChange('sideupBaseUrl', e.target.value)}
                      placeholder="https://eg.dev.sideup.org"
                    />
                    <p className="text-xs text-muted-foreground">
                      {t("Main API base URL for Sideup")}
                    </p>
                  </div>

                  <div className="grid gap-2">
                    <Label htmlFor="sideupPricingServiceUrl">{t("Pricing Service URL")}</Label>
                    <Input
                      id="sideupPricingServiceUrl"
                      value={sideupSettings.sideupPricingServiceUrl}
                      onChange={(e) => handleSettingsChange('sideupPricingServiceUrl', e.target.value)}
                      placeholder="https://pricing-service.sideup.co/api"
                    />
                    <p className="text-xs text-muted-foreground">
                      {t("Pricing service API URL")}
                    </p>
                  </div>

                  <div className="grid gap-2">
                    <Label htmlFor="sideupTenant">{t("Country/Tenant")}</Label>
                    <Select 
                      value={sideupSettings.sideupTenant} 
                      onValueChange={(value) => handleSettingsChange('sideupTenant', value)}
                    >
                      <SelectTrigger>
                        <SelectValue placeholder={t("Select country")} />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectItem value="eg">🇪🇬 Egypt (eg)</SelectItem>
                        <SelectItem value="sa">🇸🇦 Saudi Arabia (sa)</SelectItem>
                      </SelectContent>
                    </Select>
                    <p className="text-xs text-muted-foreground">
                      {t("Select your country for pricing")}
                    </p>
                  </div>

                  <div className="grid gap-2">
                    <Label htmlFor="sideupUsername">{t("Sideup Email")}</Label>
                    <Input
                      id="sideupUsername"
                      type="email"
                      value={sideupSettings.sideupUsername}
                      onChange={(e) => handleSettingsChange('sideupUsername', e.target.value)}
                      placeholder={t("Enter your Sideup email")}
                    />
                  </div>

                  <div className="grid gap-2">
                    <Label htmlFor="sideupPassword">{t("Sideup Password")}</Label>
                    <Input
                      id="sideupPassword"
                      type="password"
                      value={sideupSettings.sideupPassword}
                      onChange={(e) => handleSettingsChange('sideupPassword', e.target.value)}
                      placeholder={t("Enter your Sideup password")}
                    />
                  </div>

                  <div className="grid gap-2">
                    <Label>{t("Test Connection")}</Label>
                    <Button 
                      type="button" 
                      variant="outline" 
                      onClick={testConnection}
                      disabled={testingConnection}
                      className="w-full"
                    >
                      {testingConnection ? (
                        <><Loader2 className="h-4 w-4 mr-2 animate-spin" /> {t("Testing...")}</>
                      ) : connectionStatus === 'success' ? (
                        <><CheckCircle className="h-4 w-4 mr-2 text-green-500" /> {t("Connected")}</>
                      ) : (
                        <>{t("Test Connection")}</>
                      )}
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>

            {/* Info for Superadmin */}
            <div className="p-4 bg-blue-50 border border-blue-200 rounded-lg">
              <p className="text-sm text-blue-800">
                ℹ️ {t("These API settings will be used for all merchants. Merchants can only enable/disable SideUp and select which couriers to work with.")}
              </p>
            </div>
          </>
        )}

        {/* ========== MERCHANT VIEW ========== */}
        {isMerchant && (
          <>
            {/* Enable/Disable Toggle */}
            <div className="flex items-center justify-between p-4 border rounded-lg bg-muted/30">
              <div className="space-y-0.5">
                <Label className="text-base font-medium">{t("Enable SideUp Shipping")}</Label>
                <p className="text-sm text-muted-foreground">
                  {t("Allow customers to use SideUp shipping for their orders")}
                </p>
              </div>
              <input
                type="checkbox"
                checked={enableSideup}
                onChange={(e) => setEnableSideup(e.target.checked)}
                className="h-5 w-5 rounded border-gray-300 text-primary focus:ring-primary cursor-pointer"
              />
            </div>

            {/* Courier Selection - Shows when enabled */}
            {enableSideup && (
              <Card>
                <CardHeader>
                  <div className="flex items-center justify-between">
                    <div>
                      <CardTitle className="text-lg flex items-center gap-2">
                        <Truck className="h-5 w-5" />
                        {t("Shipping Couriers")}
                      </CardTitle>
                      <CardDescription>
                        {t("Select which shipping companies you want to work with")}
                      </CardDescription>
                    </div>
                    <div className="flex gap-2">
                      <Button 
                        type="button" 
                        variant="outline" 
                        size="sm"
                        onClick={loadAvailableCouriers}
                        disabled={loadingCouriers}
                      >
                        {loadingCouriers ? (
                          <><Loader2 className="h-4 w-4 mr-2 animate-spin" /> {t("Loading...")}</>
                        ) : (
                          t("Refresh Couriers")
                        )}
                      </Button>
                      <Button 
                        type="button" 
                        variant="outline" 
                        size="sm"
                        onClick={toggleAllCouriers}
                      >
                        {selectedCouriers.length === availableCouriers.length 
                          ? t("Deselect All") 
                          : t("Select All")
                        }
                      </Button>
                    </div>
                  </div>
                </CardHeader>
                <CardContent>
                  <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    {availableCouriers.map((courier) => {
                      const isSelected = selectedCouriers.includes(courier.id);
                      return (
                        <div
                          key={courier.id}
                          onClick={() => toggleCourier(courier.id)}
                          className={`
                            flex items-center gap-3 p-4 border rounded-lg cursor-pointer transition-all
                            ${isSelected 
                              ? 'border-primary bg-primary/5 ring-1 ring-primary' 
                              : 'border-border hover:border-muted-foreground/50 hover:bg-muted/30'
                            }
                          `}
                        >
                          <div className="flex items-center justify-center w-10 h-10 rounded-full bg-muted text-2xl">
                            {courier.logo}
                          </div>
                          <div className="flex-1">
                            <p className="font-medium">{courier.name}</p>
                          </div>
                          <input
                            type="checkbox"
                            checked={isSelected}
                            onChange={() => {}}
                            className="h-5 w-5 rounded border-gray-300 text-primary focus:ring-primary pointer-events-none"
                          />
                        </div>
                      );
                    })}
                  </div>
                  
                  {selectedCouriers.length === 0 && (
                    <p className="text-sm text-muted-foreground mt-4 text-center py-2 bg-yellow-50 rounded-lg border border-yellow-200">
                      ⚠️ {t("No couriers selected. All available couriers will be shown to customers.")}
                    </p>
                  )}
                  
                  {selectedCouriers.length > 0 && (
                    <div className="mt-4 flex items-center gap-2 flex-wrap">
                      <span className="text-sm text-muted-foreground">{t("Selected")}:</span>
                      {selectedCouriers.map(id => {
                        const courier = availableCouriers.find(c => c.id === id);
                        return courier ? (
                          <Badge key={id} variant="secondary">
                            {courier.logo} {courier.name}
                          </Badge>
                        ) : (
                          <Badge key={id} variant="secondary">
                            📦 {id}
                          </Badge>
                        );
                      })}
                    </div>
                  )}
                </CardContent>
              </Card>
            )}
          </>
        )}
      </form>
    </SettingsSection>
  );
}
