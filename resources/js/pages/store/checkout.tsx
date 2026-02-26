import React, { useState, useEffect } from 'react';

// Extend Window interface for Stripe and Cashfree
declare global {
  interface Window {
    Stripe: any;
    Cashfree: any;
  }
}
import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import StoreLayout from '@/layouts/StoreLayout';
import { ChevronRight, CreditCard, Truck, MapPin, User, Mail, Phone, Check, Lock } from 'lucide-react';
import { getImageUrl } from '@/utils/image-helper';
import { formatCurrency } from '@/utils/currency-formatter';
import { handleOrderPlacement as handleCashfreeOrderPlacement, CashfreePaymentData } from '@/utils/cashfree-payment';
import { handleOrderPlacement as handleRazorpayOrderPlacement } from '@/utils/razorpay-payment';
import '../../../css/cashfree-modal-fix.css';

interface CartItem {
  id: number;
  name: string;
  price: number;
  sale_price?: number;
  cover_image: string;
  quantity: number;
  stock: number;
  is_active: boolean;
  category: {
    id: number;
    name: string;
  };
}

interface CartSummary {
  subtotal: number;
  discount: number;
  shipping: number;
  tax: number;
  total: number;
}

interface User {
  id: number;
  name: string;
  email: string;
  phone: string;
  address: {
    street: string;
    city: string;
    state: string;
    zip: string;
    country: string;
  };
}

interface ShippingMethod {
  id: number;
  name: string;
  description: string;
  cost: number;
  delivery_time: string;
  type: string;
  zone_type: string;
  countries: string;
  min_order_amount: number;
  handling_fee: number;
}

interface CheckoutProps {
  cartItems: CartItem[];
  cartSummary: CartSummary;
  shippingMethods: ShippingMethod[];
  enabledPaymentMethods?: any;
  hasDropshippingProducts?: boolean;
  user?: User;
  store: any;
  storeContent?: any;
  theme?: string;
  cartCount?: number;
  wishlistCount?: number;
  isLoggedIn?: boolean;
  userName?: string;
  countries?: any[];
  customPages?: Array<{
    id: number;
    name: string;
    href: string;
  }>;
}

export default function Checkout({
  cartItems = [],
  cartSummary,
  shippingMethods = [],
  enabledPaymentMethods = {},
  hasDropshippingProducts = false,
  user,
  store = {},
  storeContent,
  theme = 'default',
  cartCount = 0,
  wishlistCount = 0,
  isLoggedIn = true,
  userName = '',
  countries = [],
  customPages = [],
}: CheckoutProps) {
  const { t } = useTranslation();
  // Get theme-specific components
  const actualTheme = store?.theme || theme;

  // Use dynamic imports for theme-specific checkout pages to avoid circular dependencies
  const [ThemeCheckoutPage, setThemeCheckoutPage] = React.useState<React.ComponentType<any> | null>(null);

  React.useEffect(() => {
    const loadThemeCheckoutPage = async () => {
      try {
        let checkoutPageModule;
        switch (actualTheme) {
          case 'beauty-cosmetics':
            checkoutPageModule = await import('@/pages/store/beauty-cosmetics/BeautyCheckout');
            break;
          case 'fashion':
            checkoutPageModule = await import('@/pages/store/fashion/FashionCheckout');
            break;
          case 'electronics':
            checkoutPageModule = await import('@/pages/store/electronics/ElectronicsCheckout');
            break;
          case 'jewelry':
            checkoutPageModule = await import('@/pages/store/jewelry/JewelryCheckout');
            break;
          case 'watches':
            checkoutPageModule = await import('@/pages/store/watches/WatchesCheckout');
            break;
          case 'furniture-interior':
            checkoutPageModule = await import('@/pages/store/furniture-interior/FurnitureCheckout');
            break;
          case 'cars-automotive':
            checkoutPageModule = await import('@/pages/store/cars-automotive/CarsCheckout');
            break;
          case 'baby-kids':
            checkoutPageModule = await import('@/pages/store/baby-kids/BabyKidsCheckout');
            break;
          case 'perfume-fragrances':
            checkoutPageModule = await import('@/pages/store/perfume-fragrances/PerfumeCheckout');
            break;
          default:
            setThemeCheckoutPage(null);
            return;
        }
        setThemeCheckoutPage(() => checkoutPageModule.default);
      } catch (error) {
        console.error('Failed to load theme checkout page:', error);
        setThemeCheckoutPage(null);
      }
    };

    if (actualTheme !== 'default' && actualTheme !== 'home-accessories') {
      loadThemeCheckoutPage();
    }
  }, [actualTheme]);

  // If theme has a specific checkout page, use it
  if (ThemeCheckoutPage) {
    return (
      <ThemeCheckoutPage
        cartItems={cartItems}
        cartSummary={cartSummary}
        shippingMethods={shippingMethods}
        enabledPaymentMethods={enabledPaymentMethods}
        hasDropshippingProducts={hasDropshippingProducts}
        user={user}
        store={store}
        storeContent={storeContent}
        cartCount={cartCount}
        wishlistCount={wishlistCount}
        isLoggedIn={isLoggedIn}
        userName={userName}
        countries={countries}
        customPages={customPages}
      />
    );
  }

  const storeSlug = store.slug || 'demo';
  const { props } = usePage();
  const storeSettings = props.storeSettings || {};
  const currencies = props.currencies || [];

  // Default user data if user is undefined
  const defaultUser = {
    id: 0,
    name: userName || '',
    email: '',
    phone: '',
    address: {
      street: '',
      city: '',
      state: '',
      zip: '',
      country: 'United States'
    }
  };

  // Use user data if available, otherwise use default
  const userData = user || defaultUser;
  // Checkout steps
  const steps = [
    { id: 'shipping', name: 'Shipping' },
    { id: 'review', name: 'Review' },
    { id: 'payment', name: 'Payment' },
  ];

  const [currentStep, setCurrentStep] = useState('shipping');

  // Shipping form state
  const [shippingFirstName, setShippingFirstName] = useState(userData.name.split(' ')[0] || '');
  const [shippingLastName, setShippingLastName] = useState(userData.name.split(' ')[1] || '');
  const [shippingEmail, setShippingEmail] = useState(userData.email);
  const [shippingPhone, setShippingPhone] = useState(userData.phone);
  const [shippingStreet, setShippingStreet] = useState(userData.address.street);
  const [shippingCity, setShippingCity] = useState(userData.address.city);
  const [shippingState, setShippingState] = useState(userData.address.state);
  const [shippingZip, setShippingZip] = useState(userData.address.zip);
  const [shippingCountry, setShippingCountry] = useState(userData.address.country);
  const [states, setStates] = useState([]);
  const [cities, setCities] = useState([]);
  const [loadingStates, setLoadingStates] = useState(false);
  const [loadingCities, setLoadingCities] = useState(false);
  const [selectedCountryName, setSelectedCountryName] = useState('');
  const [selectedStateName, setSelectedStateName] = useState('');
  const [selectedCityName, setSelectedCityName] = useState('');
  const [selectedShippingId, setSelectedShippingId] = useState<number | null>(null);
  const [shippingErrors, setShippingErrors] = useState<Record<string, string>>({});

  // Sideup shipping state
  const [shippingOptions, setShippingOptions] = useState<any[]>([]);
  const [loadingShippingOptions, setLoadingShippingOptions] = useState(false);
  const [selectedCourierIndex, setSelectedCourierIndex] = useState<number | null>(null);
  const [isInternational, setIsInternational] = useState(false);
  const [isDomestic, setIsDomestic] = useState(false);
  const [zones, setZones] = useState<any[]>([]);
  const [areas, setAreas] = useState<any[]>([]);
  const [selectedZoneId, setSelectedZoneId] = useState<number | null>(null);
  const [selectedAreaId, setSelectedAreaId] = useState<number | null>(null);
  
  // COD support for international shipping
  const [countrySupportsCOD, setCountrySupportsCOD] = useState(true);
  const COD_SUPPORTED_COUNTRIES = ['SA', 'SAU', 'AE', 'UAE', 'KW', 'KWT', 'BH', 'BHR', 'OM', 'OMN', 'QA', 'QAT'];
  
  // SideUp countries state
  const [sideupCountries, setSideupCountries] = useState<any[]>([]);
  const [loadingSideupCountries, setLoadingSideupCountries] = useState(false);

  // Billing form state
  const [sameAsShipping, setSameAsShipping] = useState(true);
  const [billingFirstName, setBillingFirstName] = useState(userData.name.split(' ')[0] || '');
  const [billingLastName, setBillingLastName] = useState(userData.name.split(' ')[1] || '');
  const [billingEmail, setBillingEmail] = useState(userData.email);
  const [billingPhone, setBillingPhone] = useState(userData.phone);
  const [billingStreet, setBillingStreet] = useState(userData.address.street);
  const [billingCity, setBillingCity] = useState(userData.address.city);
  const [billingState, setBillingState] = useState(userData.address.state);
  const [billingZip, setBillingZip] = useState(userData.address.zip);
  const [billingCountry, setBillingCountry] = useState(userData.address.country);
  const [billingStates, setBillingStates] = useState([]);
  const [billingCities, setBillingCities] = useState([]);
  const [loadingBillingStates, setLoadingBillingStates] = useState(false);
  const [loadingBillingCities, setLoadingBillingCities] = useState(false);

  // Keep billing in sync with shipping when "Same as shipping" is checked (avoids filling data twice)
  React.useEffect(() => {
    if (sameAsShipping) {
      setBillingFirstName(shippingFirstName);
      setBillingLastName(shippingLastName);
      setBillingEmail(shippingEmail);
      setBillingPhone(shippingPhone);
      setBillingStreet(shippingStreet);
      setBillingCity(shippingCity);
      setBillingState(shippingState);
      setBillingZip(shippingZip);
      setBillingCountry(shippingCountry);
    }
  }, [sameAsShipping, shippingFirstName, shippingLastName, shippingEmail, shippingPhone, shippingStreet, shippingCity, shippingState, shippingZip, shippingCountry]);

  // When billing form is shown with a country already set (e.g. from sync), load states so State/City work like shipping form
  React.useEffect(() => {
    if (!sameAsShipping && billingCountry && billingStates.length === 0) {
      setBillingState('');
      setBillingCity('');
      setBillingCities([]);
      setLoadingBillingStates(true);
      fetch(route('api.locations.states', billingCountry))
        .then((res) => res.json())
        .then((data) => setBillingStates(data.states || []))
        .catch(() => setBillingStates([]))
        .finally(() => setLoadingBillingStates(false));
    }
  }, [sameAsShipping, billingCountry]);

  // Check for dropshipping products in cart
  const hasDropshipping = hasDropshippingProducts || cartItems.some((item: any) => item.is_dropshipping);

  // Payment form state - default to first online method when we'll detect international below
  const [paymentMethod, setPaymentMethod] = useState('cod');

  const [cardNumber, setCardNumber] = useState('');
  const [cardName, setCardName] = useState('');
  const [cardExpiry, setCardExpiry] = useState('');
  const [cardCvc, setCardCvc] = useState('');
  const [whatsappNumber, setWhatsappNumber] = useState('');
  const [paymentErrors, setPaymentErrors] = useState<Record<string, string>>({});

  // Order notes and coupon code
  const [orderNotes, setOrderNotes] = useState('');
  const [couponCode, setCouponCode] = useState('');
  const [couponApplied, setCouponApplied] = useState(false);
  const [couponDiscount, setCouponDiscount] = useState(0);
  const [apiTotal, setApiTotal] = useState(null);
  const [placingOrder, setPlacingOrder] = useState(false);

  // Load SideUp countries when store has SideUp enabled
  useEffect(() => {
    const loadSideupCountries = async () => {
      console.log('=== SideUp Countries Debug ===');
      console.log('Store:', store);
      console.log('enable_sideup_shipping:', store?.enable_sideup_shipping);
      console.log('Local countries prop:', countries);
      
      if (store?.enable_sideup_shipping) {
        setLoadingSideupCountries(true);
        console.log('SideUp is enabled, fetching countries...');
        try {
          const response = await fetch('/api/locations/sideup/countries');
          console.log('Response status:', response.status);
          const data = await response.json();
          console.log('SideUp countries response:', data);
          
          if (data.success && data.countries) {
            console.log('Setting SideUp countries (success + countries):', data.countries.length);
            setSideupCountries(data.countries);
          } else if (Array.isArray(data.countries)) {
            console.log('Setting SideUp countries (array):', data.countries.length);
            setSideupCountries(data.countries);
          } else if (Array.isArray(data)) {
            console.log('Setting SideUp countries (direct array):', data.length);
            setSideupCountries(data);
          } else {
            console.log('No countries found in response');
          }
        } catch (error) {
          console.error('Failed to load SideUp countries:', error);
          // Fallback to local countries
          setSideupCountries([]);
        } finally {
          setLoadingSideupCountries(false);
        }
      } else {
        console.log('SideUp is NOT enabled, using local countries');
      }
    };
    
    loadSideupCountries();
  }, [store?.enable_sideup_shipping]);

  // Get the countries to display (SideUp countries if enabled, otherwise local)
  const displayCountries = store?.enable_sideup_shipping && sideupCountries.length > 0 
    ? sideupCountries 
    : countries;

  // When shipping country is set (e.g. on load or sync), set isInternational so review doesn't show COD for international
  React.useEffect(() => {
    if (!shippingCountry || !displayCountries?.length) return;
    const selectedCountry = displayCountries.find((c: any) =>
      (c.country_code === shippingCountry) || (c.id?.toString() === shippingCountry) || (c.code === shippingCountry)
    );
    const code = selectedCountry?.country_code || selectedCountry?.code || shippingCountry;
    const isSaudi = ['SA', 'SAU'].includes(String(code).toUpperCase());
    setIsInternational(!isSaudi);
  }, [shippingCountry, displayCountries]);

  // For international: force online payment (no COD). For domestic + dropshipping: force COD.
  React.useEffect(() => {
    if (hasDropshipping && !isInternational) {
      setPaymentMethod('cod');
      return;
    }
    if (isInternational && ['cod', 'whatsapp', 'telegram'].includes(paymentMethod)) {
      const onlineMethods = Object.keys(enabledPaymentMethods || {}).filter(m => !['cod', 'whatsapp', 'telegram'].includes(m));
      if (onlineMethods.length > 0) {
        setPaymentMethod(onlineMethods[0]);
      }
    }
  }, [isInternational, hasDropshipping, enabledPaymentMethods]);
    
  // Debug log for displayCountries
  useEffect(() => {
    console.log('=== Display Countries Debug ===');
    console.log('sideupCountries.length:', sideupCountries.length);
    console.log('countries?.length:', countries?.length);
    console.log('Using SideUp countries:', store?.enable_sideup_shipping && sideupCountries.length > 0);
    console.log('displayCountries:', displayCountries);
  }, [sideupCountries, countries, displayCountries]);

  // Debug log for cities
  useEffect(() => {
    console.log('=== Cities Debug ===');
    console.log('cities.length:', cities.length);
    console.log('cities:', cities);
    console.log('loadingCities:', loadingCities);
    console.log('states.length:', states.length);
    console.log('isInternational:', isInternational);
    console.log('isDomestic:', isDomestic);
    if (cities.length > 0) {
      console.log('First city sample:', cities[0]);
    }
  }, [cities, loadingCities, states, isInternational, isDomestic]);

  // Handle country change for shipping
  const handleShippingCountryChange = async (countryId: string) => {
    // Find country in displayCountries - handle both SideUp format and local format
    const selectedCountry = displayCountries?.find((c: any) => 
      (c.country_code === countryId) ||
      (c.id?.toString() === countryId) || 
      (c.code === countryId)
    );
    // SideUp uses country_code, local uses code
    const countryCode = selectedCountry?.country_code || selectedCountry?.code || countryId;
    const countryName = selectedCountry?.country_name || selectedCountry?.name || '';
    // SideUp is a Saudi company - "Domestic" = Saudi Arabia, everything else is "International"
    const isSaudiArabia = ['SA', 'SAU'].includes(countryCode.toUpperCase());
    
    console.log('=== Country Selected ===');
    console.log('countryId (value):', countryId);
    console.log('countryCode:', countryCode);
    console.log('countryName:', countryName);
    console.log('isSaudiArabia (Domestic):', isSaudiArabia);
    console.log('selectedCountry object:', selectedCountry);

    setSelectedCountryName(countryName);
    setShippingCountry(countryId);
    setShippingState('');
    setShippingCity('');
    setSelectedStateName('');
    setSelectedCityName('');
    setStates([]);
    setCities([]);
    setShippingOptions([]);
    setSelectedCourierIndex(null);
    setIsInternational(!isSaudiArabia);
    setIsDomestic(isSaudiArabia);
    setZones([]);
    setAreas([]);
    setSelectedZoneId(null);
    setSelectedAreaId(null);
    
    // Check if country supports COD for international shipping
    const supportsCOD = COD_SUPPORTED_COUNTRIES.includes(countryCode.toUpperCase());
    setCountrySupportsCOD(supportsCOD);
    
    // If international shipping, auto-select first online payment method
    if (!isSaudiArabia && (paymentMethod === 'cod' || paymentMethod === 'whatsapp' || paymentMethod === 'telegram')) {
      // Find first available online payment method
      const onlineMethods = Object.keys(enabledPaymentMethods).filter(m => !['cod', 'whatsapp', 'telegram'].includes(m));
      if (onlineMethods.length > 0) {
        setPaymentMethod(onlineMethods[0]);
      }
    }
    
    console.log('=== Shipping Type & Payment Check ===');
    console.log('Country code:', countryCode);
    console.log('Is International:', !isSaudiArabia);
    console.log('Supports COD:', supportsCOD);

    // Only use Sideup if store has it enabled
    if (countryId && store?.enable_sideup_shipping) {
      if (isSaudiArabia) {
        // Domestic (Saudi Arabia) - Load cities directly (simplified)
        console.log('=== Loading SAUDI ARABIA (Domestic) ===');
        setLoadingCities(true);
        try {
          const citiesResponse = await fetch(route('api.locations.sideup.domestic.cities'));
          const citiesData = await citiesResponse.json();
          console.log('Saudi Arabia domestic cities response:', citiesData);
          if (citiesData.success && citiesData.cities) {
            setCities(citiesData.cities);
          }

          // Load zones in background (optional - for shipping calculation)
          const zonesResponse = await fetch(route('api.locations.sideup.domestic.zones'));
          const zonesData = await zonesResponse.json();
          if (zonesData.success && zonesData.zones) {
            setZones(zonesData.zones);
            // Auto-select first zone if available (can be changed by user if needed)
            if (zonesData.zones.length > 0) {
              const firstZone = zonesData.zones[0];
              setSelectedZoneId(firstZone.id || firstZone.zone_id);
            }
          }
        } catch (error) {
          console.error('Failed to load domestic locations:', error);
        } finally {
          setLoadingCities(false);
        }
      } else {
        // International - Load states from Sideup
        console.log('=== Loading INTERNATIONAL ===');
        console.log('Country code for states:', countryCode);
        setLoadingStates(true);
        try {
          const response = await fetch(route('api.locations.sideup.states', countryCode));
          const data = await response.json();
          console.log('States response for', countryCode, ':', data);
          
          if (data.success && data.states && data.states.length > 0) {
            setStates(data.states);
          } else {
            // No states for this country - load cities directly with null state
            console.log('No states found, loading cities directly for country:', countryCode);
            setStates([]);
            
            // Load cities directly without state
            setLoadingCities(true);
            try {
              const citiesResponse = await fetch(route('api.locations.sideup.cities', { stateName: 'null', countryCode: countryCode }));
              const citiesData = await citiesResponse.json();
              console.log('Cities response (no state):', citiesData);
              if (citiesData.success && citiesData.cities) {
                setCities(citiesData.cities);
              }
            } catch (citiesError) {
              console.error('Failed to load cities:', citiesError);
              setCities([]);
            } finally {
              setLoadingCities(false);
            }
          }
        } catch (error) {
          console.error('Failed to load states:', error);
          setStates([]);
        } finally {
          setLoadingStates(false);
        }
      }
    } else if (countryId) {
      // Fallback to local API if Sideup is not enabled
      setLoadingStates(true);
      try {
        const response = await fetch(route('api.locations.states', countryId));
        const data = await response.json();
        setStates(data.states || []);
      } catch (error) {
        console.error('Failed to load states:', error);
        setStates([]);
      } finally {
        setLoadingStates(false);
      }
    }
  };

  // Handle state change for shipping (International)
  const handleShippingStateChange = async (stateId: string) => {
    const selectedState = states.find((s: any) => 
      (s.id?.toString() === stateId) || 
      (s.Code === stateId) || 
      (s.code === stateId)
    );
    const stateName = selectedState?.name || selectedState?.Name || selectedState?.state_name || '';
    setSelectedStateName(stateName);
    setShippingState(stateId);
    setShippingCity('');
    setSelectedCityName('');
    setCities([]);
    setShippingOptions([]);
    setSelectedCourierIndex(null);

    // Only use Sideup if store has it enabled
    if (isInternational && shippingCountry && store?.enable_sideup_shipping) {
      // Find country in displayCountries - handle both SideUp format and local format
      const selectedCountry = displayCountries?.find((c: any) => 
        (c.country_code === shippingCountry) ||
        (c.id?.toString() === shippingCountry) || 
        (c.code === shippingCountry)
      );
      const countryCode = selectedCountry?.country_code || selectedCountry?.code || shippingCountry;

      console.log('Loading cities for state:', stateName, 'country:', countryCode);

      setLoadingCities(true);
      try {
        // Use Sideup API for international cities
        const stateParam = stateName || 'null';
        const response = await fetch(route('api.locations.sideup.cities', { stateName: stateParam, countryCode: countryCode }));
        const data = await response.json();
        console.log('Cities response:', data);
        if (data.success && data.cities) {
          setCities(data.cities);
        }
      } catch (error) {
        console.error('Failed to load cities:', error);
        setCities([]);
      } finally {
        setLoadingCities(false);
      }
    } else if (stateId) {
      // Fallback to local API
      setLoadingCities(true);
      try {
        const response = await fetch(route('api.locations.cities', stateId));
        const data = await response.json();
        setCities(data.cities || []);
      } catch (error) {
        console.error('Failed to load cities:', error);
        setCities([]);
      } finally {
        setLoadingCities(false);
      }
    }
  };

  // Handle zone change for domestic shipping
  const handleZoneChange = async (zoneId: number) => {
    setSelectedZoneId(zoneId);
    setAreas([]);
    setSelectedAreaId(null);
    setShippingOptions([]);
    setSelectedCourierIndex(null);

    // Only use Sideup if store has it enabled
    if (zoneId && store?.enable_sideup_shipping) {
      try {
        const response = await fetch(route('api.locations.sideup.domestic.areas', zoneId));
        const data = await response.json();
        if (data.success) {
          setAreas(data.areas || []);
        }
      } catch (error) {
        console.error('Failed to load areas:', error);
        setAreas([]);
      }
    }
  };

  // Handle area change for domestic shipping
  const handleAreaChange = async (areaId: number) => {
    setSelectedAreaId(areaId);
    setShippingOptions([]);
    setSelectedCourierIndex(null);

    if (areaId) {
      try {
        const response = await fetch(route('api.locations.sideup.domestic.couriers', areaId));
        const data = await response.json();
        if (data.success) {
          // Load couriers, then calculate prices
          // We'll calculate prices when city/area is selected
        }
      } catch (error) {
        console.error('Failed to load couriers:', error);
      }
    }
  };

  // Calculate shipping options when address is complete
  const calculateShippingOptions = async () => {
    console.log('=== calculateShippingOptions called ===');
    console.log('store.enable_sideup_shipping:', store?.enable_sideup_shipping);
    console.log('shippingCountry:', shippingCountry);
    console.log('shippingCity:', shippingCity);
    
    // Check if store has Sideup shipping enabled
    if (!store?.enable_sideup_shipping) {
      console.log('❌ SideUp NOT enabled for this store');
      setShippingOptions([]);
      return;
    }

    if (!shippingCountry || !shippingCity) {
      console.log('❌ Missing country or city');
      return;
    }
    
    console.log('✅ Proceeding to calculate shipping...');

    setLoadingShippingOptions(true);
    try {
      // Find country in displayCountries - handle both SideUp format and local format
      const selectedCountry = displayCountries?.find((c: any) => 
        (c.country_code === shippingCountry) ||
        (c.id?.toString() === shippingCountry) || 
        (c.code === shippingCountry)
      );
      const countryCode = selectedCountry?.country_code || selectedCountry?.code || shippingCountry;
      const isSaudiArabia = ['SA', 'SAU'].includes(countryCode.toUpperCase());

      // Calculate total weight
      const totalWeight = cartItems.reduce((sum: number, item: any) => {
        const itemWeight = item.product?.weight || 0.5;
        return sum + (itemWeight * item.quantity);
      }, 0);

      const shippingData: any = {
        store_id: store.id,
        country_code: countryCode,
        city_name: selectedCityName || shippingCity,
        postal_code: shippingZip,
        payment_method: paymentMethod === 'cod' ? 'COD' : 'PREPAID',
        cod: paymentMethod === 'cod' ? (apiTotal || 0) : 0,
      };

      if (isSaudiArabia) {
        // Domestic shipping (Saudi Arabia)
        shippingData.from_zone = selectedZoneId;
        shippingData.to_zone = selectedZoneId;
        shippingData.drop_area_id = selectedAreaId;
      } else {
        // International shipping (all other countries including Egypt)
        shippingData.state_name = selectedStateName || null;
      }

      console.log('=== Calculating Shipping ===');
      console.log('Shipping data:', shippingData);
      
      const response = await fetch(route('api.cart.calculate-shipping'), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        body: JSON.stringify(shippingData)
      });

      const data = await response.json();
      console.log('Shipping response:', data);

      if (data.success && data.options) {
        console.log('Shipping options found:', data.options.length);
        console.log('Shipping options data:', data.options);
        // Verify each option has required fields
        data.options.forEach((opt: any, i: number) => {
          console.log(`Option ${i}:`, {
            courier_id: opt.courier_id,
            courier_name: opt.courier_name,
            price: opt.price,
          });
        });
        setShippingOptions(data.options);
        // Auto-select cheapest option (use index 0 after sorting)
        if (data.options.length > 0 && selectedCourierIndex === null) {
          // Sort by price and auto-select cheapest (index 0)
          const sortedOptions = [...data.options].sort((a: any, b: any) => (a.price || 0) - (b.price || 0));
          const cheapestIndex = data.options.findIndex((opt: any) => opt === sortedOptions[0]);
          setSelectedCourierIndex(cheapestIndex >= 0 ? cheapestIndex : 0);
        }
      } else {
        setShippingOptions([]);
      }
    } catch (error) {
      console.error('Failed to calculate shipping:', error);
      setShippingOptions([]);
    } finally {
      setLoadingShippingOptions(false);
    }
  };

  // Calculate shipping when address changes
  React.useEffect(() => {
    if (shippingCountry && shippingCity && (isInternational ? selectedStateName !== undefined : isDomestic ? selectedAreaId : true)) {
      const timeoutId = setTimeout(() => {
        calculateShippingOptions();
      }, 500); // Debounce

      return () => clearTimeout(timeoutId);
    }
  }, [shippingCountry, shippingCity, selectedStateName, selectedCityName, selectedZoneId, selectedAreaId, paymentMethod, cartItems]);

  // Handle country change for billing
  const handleBillingCountryChange = async (countryId: string) => {
    setBillingCountry(countryId);
    setBillingState('');
    setBillingCity('');
    setBillingStates([]);
    setBillingCities([]);

    if (countryId) {
      setLoadingBillingStates(true);
      try {
        const response = await fetch(route('api.locations.states', countryId));
        const data = await response.json();
        setBillingStates(data.states || []);
      } catch (error) {
        console.error('Failed to load states:', error);
        setBillingStates([]);
      } finally {
        setLoadingBillingStates(false);
      }
    }
  };

  // Handle state change for billing
  const handleBillingStateChange = async (stateId: string) => {
    setBillingState(stateId);
    setBillingCity('');
    setBillingCities([]);

    if (stateId) {
      setLoadingBillingCities(true);
      try {
        const response = await fetch(route('api.locations.cities', stateId));
        const data = await response.json();
        setBillingCities(data.cities || []);
      } catch (error) {
        console.error('Failed to load cities:', error);
        setBillingCities([]);
      } finally {
        setLoadingBillingCities(false);
      }
    }
  };

  // Handle shipping form submission
  const handleShippingSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    // Reset errors
    setShippingErrors({});

    // Simple validation
    const newErrors: Record<string, string> = {};

    if (!shippingFirstName) {
      newErrors.shippingFirstName = 'First name is required';
    }

    if (!shippingLastName) {
      newErrors.shippingLastName = 'Last name is required';
    }

    if (!shippingEmail) {
      newErrors.shippingEmail = 'Email is required';
    } else if (!/\S+@\S+\.\S+/.test(shippingEmail)) {
      newErrors.shippingEmail = 'Email is invalid';
    }

    if (!shippingPhone) {
      newErrors.shippingPhone = 'Phone number is required';
    }

    if (!shippingStreet) {
      newErrors.shippingStreet = 'Street address is required';
    }

    if (!shippingCity) {
      newErrors.shippingCity = 'City is required';
    }

    if (isInternational && !shippingState && states.length > 0) {
      newErrors.shippingState = 'State is required';
    }

    // Zone and Area are now optional for Egypt (domestic)
    // if (isDomestic && !selectedZoneId) {
    //   newErrors.shippingZone = 'Zone is required';
    // }
    // if (isDomestic && !selectedAreaId) {
    //   newErrors.shippingArea = 'Area is required';
    // }

    if (!shippingZip) {
      newErrors.shippingZip = 'ZIP code is required';
    }

    if (Object.keys(newErrors).length > 0) {
      setShippingErrors(newErrors);
      return;
    }

    // Proceed to review step
    setCurrentStep('review');
  };

  // Handle payment form submission
  const handlePaymentSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    // Reset errors
    setPaymentErrors({});

    // Validate WhatsApp number if WhatsApp payment is selected
    if (paymentMethod === 'whatsapp') {
      const newErrors: Record<string, string> = {};

      if (!whatsappNumber) {
        newErrors.whatsappNumber = 'WhatsApp number is required';
      } else {
        // Basic phone number validation (digits only, 10-15 characters)
        const phoneRegex = /^[+]?[0-9]{10,15}$/;
        if (!phoneRegex.test(whatsappNumber.replace(/\s+/g, ''))) {
          newErrors.whatsappNumber = 'Please enter a valid WhatsApp number';
        }
      }

      if (Object.keys(newErrors).length > 0) {
        setPaymentErrors(newErrors);
        return;
      }
    }

    // Proceed to review step
    setCurrentStep('review');
  };

  // Handle WhatsApp number validation on input change
  const handleWhatsAppNumberChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const value = e.target.value;
    setWhatsappNumber(value);

    // Clear previous errors
    if (paymentErrors.whatsappNumber) {
      setPaymentErrors(prev => ({ ...prev, whatsappNumber: '' }));
    }

    // Real-time validation
    if (value && paymentMethod === 'whatsapp') {
      const phoneRegex = /^[+]?[0-9]{10,15}$/;
      if (!phoneRegex.test(value.replace(/\s+/g, ''))) {
        setPaymentErrors(prev => ({ ...prev, whatsappNumber: 'Please enter a valid WhatsApp number' }));
      }
    }
  };

  // Handle order placement
  const handlePlaceOrder = async () => {
    // Validate WhatsApp number if WhatsApp payment is selected
    if (paymentMethod === 'whatsapp') {
      const newErrors: Record<string, string> = {};

      if (!whatsappNumber) {
        newErrors.whatsappNumber = 'WhatsApp number is required';
      } else {
        const phoneRegex = /^[+]?[0-9]{10,15}$/;
        if (!phoneRegex.test(whatsappNumber.replace(/\s+/g, ''))) {
          newErrors.whatsappNumber = 'Please enter a valid WhatsApp number';
        }
      }

      if (Object.keys(newErrors).length > 0) {
        setPaymentErrors(newErrors);
        return; // Stop execution if validation fails
      }
    }

    const orderData = {
      store_id: store.id,
      customer_first_name: shippingFirstName,
      customer_last_name: shippingLastName,
      customer_email: shippingEmail,
      customer_phone: shippingPhone,
      shipping_address: shippingStreet,
      shipping_city: shippingCity,
      shipping_state: shippingState,
      shipping_postal_code: shippingZip,
      shipping_country: shippingCountry,
      from_zone: selectedZoneId,
      to_zone: selectedZoneId,
      drop_area_id: selectedAreaId,
      billing_address: sameAsShipping ? shippingStreet : billingStreet,
      billing_city: sameAsShipping ? shippingCity : billingCity,
      billing_state: sameAsShipping ? shippingState : billingState,
      billing_postal_code: sameAsShipping ? shippingZip : billingZip,
      billing_country: sameAsShipping ? shippingCountry : billingCountry,
      payment_method: paymentMethod,
      shipping_method_id: selectedShippingId,
      selected_courier_id: selectedCourierIndex !== null ? shippingOptions[selectedCourierIndex]?.courier_id : null,
      selected_courier_name: selectedCourierIndex !== null ? shippingOptions[selectedCourierIndex]?.courier_name : null,
      selected_shipping_price: selectedCourierIndex !== null ? shippingOptions[selectedCourierIndex]?.price : null,
      notes: orderNotes,
      coupon_code: couponApplied ? couponCode : null,
      whatsapp_number: paymentMethod === 'whatsapp' ? whatsappNumber : undefined,
    };
    
    // Debug: Log shipping data
    console.log('===========================================');
    console.log('=== ORDER SUBMISSION DEBUG ===');
    console.log('===========================================');
    console.log('Store SideUp Enabled:', store?.enable_sideup_shipping);
    console.log('Is International:', isInternational);
    console.log('selectedCourierIndex:', selectedCourierIndex);
    console.log('shippingOptions length:', shippingOptions.length);
    console.log('shippingOptions:', shippingOptions);
    
    if (selectedCourierIndex !== null && shippingOptions[selectedCourierIndex]) {
      console.log('=== SELECTED COURIER ===');
      console.log('Full object:', shippingOptions[selectedCourierIndex]);
      console.log('courier_id:', shippingOptions[selectedCourierIndex]?.courier_id);
      console.log('courier_name:', shippingOptions[selectedCourierIndex]?.courier_name);
      console.log('price:', shippingOptions[selectedCourierIndex]?.price);
    } else {
      console.log('=== NO COURIER SELECTED ===');
      console.log('Reason: selectedCourierIndex is', selectedCourierIndex);
    }
    
    console.log('=== ORDER DATA BEING SENT ===');
    console.log('selected_courier_id:', orderData.selected_courier_id);
    console.log('selected_courier_name:', orderData.selected_courier_name);
    console.log('selected_shipping_price:', orderData.selected_shipping_price);
    console.log('===========================================');

    // Use appropriate utility based on payment method
    if (paymentMethod === 'cashfree') {
      await handleCashfreeOrderPlacement(orderData, storeSlug, (error: string) => {
        setPaymentErrors({ general: error });
      });
    } else if (paymentMethod === 'razorpay') {
      await handleRazorpayOrderPlacement(
        orderData,
        storeSlug,
        (orderNumber: string) => {
          // Redirect to success page
          window.location.href = route('store.order-confirmation', {
            storeSlug,
            orderNumber
          });
        },
        (error: string) => {
          setPaymentErrors({ general: error });
        }
      );
    } else if (['stripe', 'paypal', 'payfast', 'mercadopago'].includes(paymentMethod)) {
      // Online redirect payment: use fetch so we can redirect to checkout_url from response
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
      if (!csrfToken) {
        setPaymentErrors({ general: 'Security token missing. Please refresh the page.' });
        return;
      }
      const formData = new FormData();
      formData.append('_token', csrfToken);
      Object.entries(orderData).forEach(([key, value]) => {
        if (value !== undefined && value !== null) {
          formData.append(key, value.toString());
        }
      });
      try {
        const res = await fetch(route('store.order.place', { storeSlug }), {
          method: 'POST',
          body: formData,
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
          },
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.success && data.redirect_url) {
          window.location.href = data.redirect_url;
          return;
        }
        setPaymentErrors({ general: data.error || data.message || data.payment || 'Payment could not be started. Please try again.' });
      } catch (err: any) {
        setPaymentErrors({ general: err?.message || 'Network error. Please try again.' });
      } finally {
        setPlacingOrder(false);
      }
    } else {
      // COD, WhatsApp, Telegram, etc.: form submit (server redirects to confirmation)
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = route('store.order.place', { storeSlug });

      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
      if (csrfToken) {
        const csrfInput = document.createElement('input');
        csrfInput.type = 'hidden';
        csrfInput.name = '_token';
        csrfInput.value = csrfToken;
        form.appendChild(csrfInput);
      }

      Object.entries(orderData).forEach(([key, value]) => {
        if (value !== undefined && value !== null) {
          const input = document.createElement('input');
          input.type = 'hidden';
          input.name = key;
          input.value = value.toString();
          form.appendChild(input);
        }
      });

      document.body.appendChild(form);
      form.submit();
    }
  };



  // Format card number with spaces
  const formatCardNumber = (value: string) => {
    const v = value.replace(/\s+/g, '').replace(/[^0-9]/gi, '');
    const matches = v.match(/\d{4,16}/g);
    const match = (matches && matches[0]) || '';
    const parts = [];

    for (let i = 0, len = match.length; i < len; i += 4) {
      parts.push(match.substring(i, i + 4));
    }

    if (parts.length) {
      return parts.join(' ');
    } else {
      return value;
    }
  };

  // Format card expiry date
  const formatCardExpiry = (value: string) => {
    const v = value.replace(/\s+/g, '').replace(/[^0-9]/gi, '');

    if (v.length >= 3) {
      return `${v.substring(0, 2)}/${v.substring(2, 4)}`;
    }

    return value;
  };

  // Get selected shipping method (built-in)
  const selectedShipping = shippingMethods.find(method => method.id === selectedShippingId);
  
  // Get selected SideUp shipping option (using index)
  const selectedSideupOption = selectedCourierIndex !== null ? shippingOptions[selectedCourierIndex] : null;

  // Calculate shipping cost (supports both built-in methods and SideUp options)
  const getShippingCost = () => {
    // First check SideUp options
    if (selectedSideupOption && selectedCourierIndex !== null) {
      return parseFloat(selectedSideupOption.price) || 0;
    }
    
    // Then check built-in shipping methods
    if (!selectedShipping) return 0;

    // For free shipping type, return 0 if minimum is met
    if (selectedShipping.type === 'free_shipping' && cartSummary.subtotal >= (selectedShipping.min_order_amount || 0)) {
      return 0;
    }

    return parseFloat(selectedShipping.cost) + parseFloat(selectedShipping.handling_fee || 0);
  };

  // Calculate updated cart summary
  const updatedCartSummary = {
    ...cartSummary,
    shipping: getShippingCost(),
    discount: couponApplied ? couponDiscount : cartSummary.discount,
    total: couponApplied ? cartSummary.subtotal - couponDiscount + getShippingCost() + cartSummary.tax : cartSummary.subtotal - cartSummary.discount + getShippingCost() + cartSummary.tax,
  };

  return (
    <>
      <Head title={`Checkout - ${store.name}`} />

      <StoreLayout
        storeName={store.name}
        logo={store.logo}
        cartCount={cartCount}
        wishlistCount={wishlistCount}
        isLoggedIn={isLoggedIn}
        userName={userName}
        customPages={customPages}
        storeContent={storeContent}
        theme={actualTheme}
      >
        {/* Hero Section */}
        <div className="bg-primary text-white py-12">
          <div className="container mx-auto px-4">
            <div className="max-w-3xl mx-auto text-center">
              <h1 className="text-3xl md:text-4xl font-bold mb-4">Checkout</h1>
              <p className="text-white/80">
                Complete your purchase securely
              </p>
            </div>
          </div>
        </div>

        {/* Breadcrumb */}
        <div className="bg-gray-50 py-4">
          <div className="container mx-auto px-4">
            <div className="flex items-center text-sm">
              <Link href={route('store.home', { storeSlug })} className="text-gray-500 hover:text-primary">Home</Link>
              <ChevronRight className="h-4 w-4 mx-2 text-gray-400" />
              <Link href={route('store.cart', { storeSlug })} className="text-gray-500 hover:text-primary">Cart</Link>
              <ChevronRight className="h-4 w-4 mx-2 text-gray-400" />
              <span className="text-gray-800 font-medium">Checkout</span>
            </div>
          </div>
        </div>

        {/* Checkout Steps */}
        <div className="bg-gradient-to-r from-gray-50 to-white border-b border-gray-200">
          <div className="container mx-auto px-4 py-8">
            <div className="max-w-3xl mx-auto">
              <div className="relative">
                {/* Progress bar background */}
                <div className="absolute inset-0 flex items-center mt-4" aria-hidden="true">
                  <div className="h-1 w-full bg-gray-200 rounded-full shadow-inner"></div>
                </div>

                {/* Progress bar filled */}
                <div className="absolute inset-0 flex items-center mt-4" aria-hidden="true">
                  <div
                    className="h-1.5 bg-gradient-to-r from-primary to-primary-600 rounded-full shadow-sm transition-all duration-500 ease-in-out"
                    style={{
                      width: `${(steps.findIndex(s => s.id === currentStep) / (steps.length - 1)) * 100}%`
                    }}
                  ></div>
                </div>

                {/* Steps */}
                <div className="relative flex justify-between">
                  {steps.map((step, stepIdx) => {
                    const isActive = currentStep === step.id;
                    const isCompleted = steps.findIndex(s => s.id === currentStep) > stepIdx;

                    return (
                      <div key={step.id} className="flex flex-col items-center">
                        <div className="flex items-center justify-center mb-2">
                          <div
                            className={`
                              h-8 w-8 rounded-full flex items-center justify-center shadow-sm
                              ${isCompleted ? 'bg-primary' : isActive ? 'bg-primary' : 'bg-white border border-gray-100'}
                              transition-all duration-300 ease-in-out
                            `}
                          >
                            {isCompleted ? (
                              <Check className="h-4 w-4 text-white" />
                            ) : (
                              <span className={`text-xs font-medium ${isActive ? 'text-white' : 'text-gray-500'}`}>
                                {stepIdx + 1}
                              </span>
                            )}
                          </div>
                        </div>
                        <div className="text-center">
                          <span
                            className={`
                              text-sm font-medium
                              ${isActive ? 'text-primary font-semibold' : isCompleted ? 'text-primary' : 'text-gray-500'}
                            `}
                          >
                            {step.name}
                          </span>
                        </div>
                      </div>
                    );
                  })}
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Content */}
        <div className="bg-white py-12">
          <div className="container mx-auto px-4">
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
              {/* Main Content */}
              <div className="lg:col-span-2">
                {/* Shipping Step */}
                {currentStep === 'shipping' && (
                  <div className="bg-white rounded-lg shadow-md overflow-hidden">
                    <div className="p-6 border-b border-gray-200">
                      <h2 className="text-lg font-medium text-gray-900">Shipping Information</h2>
                      <p className="mt-1 text-sm text-gray-500">
                        Enter your shipping details and choose a shipping method.
                      </p>
                    </div>

                    <form onSubmit={handleShippingSubmit} className="p-6">
                      <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        {/* First Name */}
                        <div>
                          <label htmlFor="shipping-first-name" className="block text-sm font-medium text-gray-700 mb-1">
                            First Name *
                          </label>
                          <div className="relative">
                            <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                              <User className="h-5 w-5 text-gray-400" />
                            </div>
                            <input
                              id="shipping-first-name"
                              type="text"
                              value={shippingFirstName}
                              onChange={(e) => setShippingFirstName(e.target.value)}
                              className={`block w-full pl-10 pr-3 py-2 border ${shippingErrors.shippingFirstName ? 'border-red-500' : 'border-gray-300'
                                } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                            />
                          </div>
                          {shippingErrors.shippingFirstName && (
                            <p className="mt-1 text-sm text-red-600">{shippingErrors.shippingFirstName}</p>
                          )}
                        </div>

                        {/* Last Name */}
                        <div>
                          <label htmlFor="shipping-last-name" className="block text-sm font-medium text-gray-700 mb-1">
                            Last Name *
                          </label>
                          <input
                            id="shipping-last-name"
                            type="text"
                            value={shippingLastName}
                            onChange={(e) => setShippingLastName(e.target.value)}
                            className={`block w-full px-3 py-2 border ${shippingErrors.shippingLastName ? 'border-red-500' : 'border-gray-300'
                              } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                          />
                          {shippingErrors.shippingLastName && (
                            <p className="mt-1 text-sm text-red-600">{shippingErrors.shippingLastName}</p>
                          )}
                        </div>

                        {/* Email */}
                        <div>
                          <label htmlFor="shipping-email" className="block text-sm font-medium text-gray-700 mb-1">
                            Email Address *
                          </label>
                          <div className="relative">
                            <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                              <Mail className="h-5 w-5 text-gray-400" />
                            </div>
                            <input
                              id="shipping-email"
                              type="email"
                              value={shippingEmail}
                              onChange={(e) => setShippingEmail(e.target.value)}
                              className={`block w-full pl-10 pr-3 py-2 border ${shippingErrors.shippingEmail ? 'border-red-500' : 'border-gray-300'
                                } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                            />
                          </div>
                          {shippingErrors.shippingEmail && (
                            <p className="mt-1 text-sm text-red-600">{shippingErrors.shippingEmail}</p>
                          )}
                        </div>

                        {/* Phone */}
                        <div>
                          <label htmlFor="shipping-phone" className="block text-sm font-medium text-gray-700 mb-1">
                            Phone Number *
                          </label>
                          <div className="relative">
                            <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                              <Phone className="h-5 w-5 text-gray-400" />
                            </div>
                            <input
                              id="shipping-phone"
                              type="tel"
                              value={shippingPhone}
                              onChange={(e) => setShippingPhone(e.target.value)}
                              className={`block w-full pl-10 pr-3 py-2 border ${shippingErrors.shippingPhone ? 'border-red-500' : 'border-gray-300'
                                } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                            />
                          </div>
                          {shippingErrors.shippingPhone && (
                            <p className="mt-1 text-sm text-red-600">{shippingErrors.shippingPhone}</p>
                          )}
                        </div>

                        {/* Street Address */}
                        <div className="md:col-span-2">
                          <label htmlFor="shipping-street" className="block text-sm font-medium text-gray-700 mb-1">
                            Street Address *
                          </label>
                          <div className="relative">
                            <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                              <MapPin className="h-5 w-5 text-gray-400" />
                            </div>
                            <input
                              id="shipping-street"
                              type="text"
                              value={shippingStreet}
                              onChange={(e) => setShippingStreet(e.target.value)}
                              className={`block w-full pl-10 pr-3 py-2 border ${shippingErrors.shippingStreet ? 'border-red-500' : 'border-gray-300'
                                } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                            />
                          </div>
                          {shippingErrors.shippingStreet && (
                            <p className="mt-1 text-sm text-red-600">{shippingErrors.shippingStreet}</p>
                          )}
                        </div>

                        {/* Country */}
                        <div>
                          <label htmlFor="shipping-country" className="block text-sm font-medium text-gray-700 mb-1">
                            Country *
                          </label>
                          <select
                            id="shipping-country"
                            value={shippingCountry}
                            onChange={(e) => handleShippingCountryChange(e.target.value)}
                            disabled={loadingSideupCountries}
                            className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                          >
                            <option value="">{loadingSideupCountries ? 'Loading countries...' : 'Select Country'}</option>
                            {displayCountries?.map((country: any) => (
                              <option 
                                key={country.id || country.country_code || country.code} 
                                value={country.country_code || country.code || country.id}
                              >
                                {country.country_name || country.name || country.Name}
                              </option>
                            ))}
                          </select>
                        </div>

                        {/* State/Province (International only - show only if there are states) */}
                        {isInternational && states.length > 0 && (
                          <div>
                            <label htmlFor="shipping-state" className="block text-sm font-medium text-gray-700 mb-1">
                              State / Province *
                            </label>
                            <select
                              id="shipping-state"
                              value={shippingState}
                              onChange={(e) => handleShippingStateChange(e.target.value)}
                              disabled={!shippingCountry || loadingStates}
                              className={`block w-full px-3 py-2 border ${shippingErrors.shippingState ? 'border-red-500' : 'border-gray-300'
                                } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                            >
                              <option value="">{loadingStates ? 'Loading...' : 'Select State'}</option>
                              {states.map((state: any) => (
                                <option 
                                  key={state.id || state.Code || state.state_code || state.state_name} 
                                  value={state.state_name || state.name || state.Name || state.Code}
                                >
                                  {state.state_name || state.name || state.Name}
                                </option>
                              ))}
                            </select>
                            {shippingErrors.shippingState && (
                              <p className="mt-1 text-sm text-red-600">{shippingErrors.shippingState}</p>
                            )}
                          </div>
                        )}

                        {/* Zone (Domestic - Egypt only) - Optional/Advanced */}
                        {isDomestic && zones.length > 0 && (
                          <div>
                            <label htmlFor="shipping-zone" className="block text-sm font-medium text-gray-700 mb-1">
                              Zone <span className="text-gray-400 text-xs">(Optional)</span>
                            </label>
                            <select
                              id="shipping-zone"
                              value={selectedZoneId || ''}
                              onChange={(e) => handleZoneChange(Number(e.target.value))}
                              disabled={!shippingCountry}
                              className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                            >
                              <option value="">Select Zone (Optional)</option>
                              {zones.map((zone: any) => (
                                <option key={zone.id || zone.zone_id} value={zone.id || zone.zone_id}>
                                  {zone.name || zone.zone_name}
                                </option>
                              ))}
                            </select>
                          </div>
                        )}

                        {/* Area (Domestic - Egypt only) - Optional/Advanced */}
                        {isDomestic && selectedZoneId && areas.length > 0 && (
                          <div>
                            <label htmlFor="shipping-area" className="block text-sm font-medium text-gray-700 mb-1">
                              Area <span className="text-gray-400 text-xs">(Optional)</span>
                            </label>
                            <select
                              id="shipping-area"
                              value={selectedAreaId || ''}
                              onChange={(e) => handleAreaChange(Number(e.target.value))}
                              className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                            >
                              <option value="">Select Area (Optional)</option>
                              {areas.map((area: any) => (
                                <option key={area.id || area.area_id} value={area.id || area.area_id}>
                                  {area.name || area.area_name}
                                </option>
                              ))}
                            </select>
                          </div>
                        )}

                        {/* City */}
                        <div>
                          <label htmlFor="shipping-city" className="block text-sm font-medium text-gray-700 mb-1">
                            City *
                          </label>
                          <select
                            id="shipping-city"
                            value={shippingCity}
                            onChange={(e) => {
                              setSelectedCityName(e.target.value);
                              setShippingCity(e.target.value);
                            }}
                            disabled={(isInternational && !shippingState && states.length > 0) || loadingCities}
                            className={`block w-full px-3 py-2 border ${shippingErrors.shippingCity ? 'border-red-500' : 'border-gray-300'
                              } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                          >
                            <option value="">{loadingCities ? 'Loading...' : 'Select City'}</option>
                            {cities.map((city: any, index: number) => {
                              // Handle both string format and object format
                              const cityName = typeof city === 'string' ? city : (city.city_name || city.name || city.Name || city.Code);
                              const cityValue = typeof city === 'string' ? city : (city.city_name || city.name || city.Name || city.id || city.Code);
                              return (
                                <option key={cityValue || index} value={cityValue}>
                                  {cityName}
                                </option>
                              );
                            })}
                          </select>
                          {shippingErrors.shippingCity && (
                            <p className="mt-1 text-sm text-red-600">{shippingErrors.shippingCity}</p>
                          )}
                        </div>

                        {/* ZIP/Postal Code */}
                        <div>
                          <label htmlFor="shipping-zip" className="block text-sm font-medium text-gray-700 mb-1">
                            ZIP / Postal Code *
                          </label>
                          <input
                            id="shipping-zip"
                            type="text"
                            value={shippingZip}
                            onChange={(e) => setShippingZip(e.target.value)}
                            className={`block w-full px-3 py-2 border ${shippingErrors.shippingZip ? 'border-red-500' : 'border-gray-300'
                              } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                          />
                          {shippingErrors.shippingZip && (
                            <p className="mt-1 text-sm text-red-600">{shippingErrors.shippingZip}</p>
                          )}
                        </div>
                      </div>

                      {/* Shipping Methods */}
                      <div className="mt-8">
                        <h3 className="text-base font-medium text-gray-900 mb-4">Shipping Method</h3>

                        {/* Sideup Shipping Options */}
                        {shippingOptions.length > 0 && (
                          <div className="space-y-3 mb-6">
                            <p className="text-sm text-gray-600 mb-2">Available shipping options:</p>
                            {loadingShippingOptions ? (
                              <p className="text-sm text-gray-500">Calculating shipping options...</p>
                            ) : (
                              shippingOptions.map((option: any, optionIndex: number) => (
                                <label
                                  key={`shipping-option-${optionIndex}`}
                                  className={`flex items-center p-4 border-2 rounded-lg cursor-pointer transition-colors ${selectedCourierIndex === optionIndex
                                    ? 'border-primary bg-primary/5'
                                    : 'border-gray-200 hover:border-gray-300'
                                    }`}
                                >
                                  <input
                                    type="radio"
                                    name="shipping-option"
                                    value={optionIndex}
                                    checked={selectedCourierIndex === optionIndex}
                                    onChange={() => {
                                      // When a SideUp courier is selected, clear any traditional shipping method selection
                                      setSelectedCourierIndex(optionIndex);
                                      setSelectedShippingId(null);
                                    }}
                                    className="h-4 w-4 text-primary focus:ring-primary"
                                  />
                                  <div className="ml-3 flex-1">
                                    <div className="flex items-center justify-between">
                                      <span className="text-sm font-medium text-gray-900">
                                        {option.courier_name}
                                      </span>
                                      <span className="text-sm font-semibold text-primary">
                                        {/* Price is already converted to store currency by backend */}
                                        {formatCurrency(option.price, storeSettings, currencies)}
                                      </span>
                                    </div>
                                    {option.estimated_days && (
                                      <p className="text-xs text-gray-500 mt-1">
                                        {t('Estimated delivery')}: {option.estimated_days} {option.estimated_days === '1' ? t('day') : t('days')}
                                      </p>
                                    )}
                                  </div>
                                </label>
                              ))
                            )}
                          </div>
                        )}

                        {/* Traditional Shipping Methods (Fallback) */}
                        <div className="space-y-4">
                          {shippingOptions.length === 0 && shippingMethods.length > 0 && (
                            <p className="text-sm text-gray-600 mb-2">Or choose from available methods:</p>
                          )}
                          {shippingMethods.length > 0 ? (
                            shippingMethods.map((method) => {
                              const shippingCost = method.type === 'free_shipping' && cartSummary.subtotal >= (method.min_order_amount || 0)
                                ? 0
                                : method.cost + (method.handling_fee || 0);

                              return (
                                <div key={method.id} className="relative bg-white border rounded-md shadow-sm p-4 flex">
                                  <div className="flex items-center h-5">
                                    <input
                                      id={`shipping-${method.id}`}
                                      name="shipping-method"
                                      type="radio"
                                      checked={selectedShippingId === method.id}
                                      onChange={() => {
                                        // When a traditional shipping method is selected, clear any SideUp courier selection
                                        setSelectedShippingId(method.id);
                                        setSelectedCourierIndex(null);
                                      }}
                                      className="h-4 w-4 text-primary focus:ring-primary border-gray-300"
                                    />
                                  </div>
                                  <label htmlFor={`shipping-${method.id}`} className="ml-3 flex flex-col cursor-pointer">
                                    <span className="block text-sm font-medium text-gray-900">{method.name}</span>
                                    <span className="block text-sm text-gray-500">
                                      {method.description || (method.delivery_time ? `Delivery in ${method.delivery_time}` : 'Standard delivery')}
                                    </span>
                                    {method.min_order_amount > 0 && (
                                      <span className="block text-xs text-gray-400">
                                        {method.type === 'free_shipping'
                                          ? `Free shipping on orders over $${method.min_order_amount}`
                                          : `Minimum order: $${method.min_order_amount}`}
                                      </span>
                                    )}
                                  </label>
                                  <span className="ml-auto text-sm font-medium text-gray-900">
                                    {shippingCost === 0 ? 'Free' : formatCurrency(shippingCost, storeSettings, currencies)}
                                  </span>
                                </div>
                              );
                            })
                          ) : (
                            <div className="text-center py-4 text-gray-500">
                              No shipping methods available
                            </div>
                          )}
                        </div>
                      </div>

                      {/* Order Notes */}
                      <div className="mt-8">
                        <label htmlFor="order-notes" className="block text-sm font-medium text-gray-700 mb-1">
                          Order Notes (Optional)
                        </label>
                        <textarea
                          id="order-notes"
                          rows={3}
                          value={orderNotes}
                          onChange={(e) => setOrderNotes(e.target.value)}
                          placeholder="Special instructions for delivery or any other notes"
                          className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                        />
                      </div>

                      <div className="mt-8 flex justify-end">
                        <button
                          type="submit"
                          className="inline-flex items-center px-6 py-3 border border-transparent rounded-md shadow-sm text-base font-medium text-white bg-primary hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary"
                        >
                          Review Order
                          <ChevronRight className="ml-2 h-5 w-5" />
                        </button>
                      </div>
                    </form>
                  </div>
                )}

                {/* Payment Step */}
                {currentStep === 'payment' && (
                  <div className="bg-white rounded-lg shadow-md overflow-hidden">
                    <div className="p-6 border-b border-gray-200">
                      <h2 className="text-lg font-medium text-gray-900">Payment Information</h2>
                      <p className="mt-1 text-sm text-gray-500">
                        Choose your payment method and enter your billing details.
                      </p>
                    </div>

                    <form onSubmit={handlePaymentSubmit} className="p-6">
                      {/* Billing Address */}
                      <div className="mb-8">
                        <h3 className="text-base font-medium text-gray-900 mb-4">Billing Address</h3>

                        <div className="mb-4">
                          <div className="flex items-center">
                            <input
                              id="same-as-shipping"
                              type="checkbox"
                              checked={sameAsShipping}
                              onChange={(e) => setSameAsShipping(e.target.checked)}
                              className="h-4 w-4 text-primary focus:ring-primary border-gray-300 rounded"
                            />
                            <label htmlFor="same-as-shipping" className="ml-2 block text-sm text-gray-700">
                              {t('Same as shipping address')}
                            </label>
                          </div>
                          {sameAsShipping && (
                            <p className="mt-2 text-sm text-gray-500">
                              {t("We'll use your shipping address for the invoice. No need to enter billing details again.")}
                            </p>
                          )}
                        </div>

                        {!sameAsShipping && (
                          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            {/* First Name */}
                            <div>
                              <label htmlFor="billing-first-name" className="block text-sm font-medium text-gray-700 mb-1">
                                First Name *
                              </label>
                              <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                  <User className="h-5 w-5 text-gray-400" />
                                </div>
                                <input
                                  id="billing-first-name"
                                  type="text"
                                  value={billingFirstName}
                                  onChange={(e) => setBillingFirstName(e.target.value)}
                                  className="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                                />
                              </div>
                            </div>

                            {/* Last Name */}
                            <div>
                              <label htmlFor="billing-last-name" className="block text-sm font-medium text-gray-700 mb-1">
                                Last Name *
                              </label>
                              <input
                                id="billing-last-name"
                                type="text"
                                value={billingLastName}
                                onChange={(e) => setBillingLastName(e.target.value)}
                                className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                              />
                            </div>

                            {/* Email */}
                            <div>
                              <label htmlFor="billing-email" className="block text-sm font-medium text-gray-700 mb-1">
                                Email Address *
                              </label>
                              <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                  <Mail className="h-5 w-5 text-gray-400" />
                                </div>
                                <input
                                  id="billing-email"
                                  type="email"
                                  value={billingEmail}
                                  onChange={(e) => setBillingEmail(e.target.value)}
                                  className="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                                />
                              </div>
                            </div>

                            {/* Phone */}
                            <div>
                              <label htmlFor="billing-phone" className="block text-sm font-medium text-gray-700 mb-1">
                                Phone Number *
                              </label>
                              <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                  <Phone className="h-5 w-5 text-gray-400" />
                                </div>
                                <input
                                  id="billing-phone"
                                  type="tel"
                                  value={billingPhone}
                                  onChange={(e) => setBillingPhone(e.target.value)}
                                  className="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                                />
                              </div>
                            </div>

                            {/* Street Address */}
                            <div className="md:col-span-2">
                              <label htmlFor="billing-street" className="block text-sm font-medium text-gray-700 mb-1">
                                Street Address *
                              </label>
                              <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                  <MapPin className="h-5 w-5 text-gray-400" />
                                </div>
                                <input
                                  id="billing-street"
                                  type="text"
                                  value={billingStreet}
                                  onChange={(e) => setBillingStreet(e.target.value)}
                                  className="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                                />
                              </div>
                            </div>

                            {/* Country */}
                            <div>
                              <label htmlFor="billing-country" className="block text-sm font-medium text-gray-700 mb-1">
                                Country *
                              </label>
                              <select
                                id="billing-country"
                                value={billingCountry}
                                onChange={(e) => handleBillingCountryChange(e.target.value)}
                                className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                              >
                                <option value="">Select Country</option>
                                {displayCountries?.map((country: any) => (
                                  <option 
                                    key={country.id || country.country_code || country.code} 
                                    value={country.country_code || country.code || country.id}
                                  >
                                    {country.country_name || country.name || country.Name}
                                  </option>
                                ))}
                              </select>
                            </div>

                            {/* State/Province */}
                            <div>
                              <label htmlFor="billing-state" className="block text-sm font-medium text-gray-700 mb-1">
                                State / Province *
                              </label>
                              <select
                                id="billing-state"
                                value={billingState}
                                onChange={(e) => handleBillingStateChange(e.target.value)}
                                disabled={!billingCountry || loadingBillingStates}
                                className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                              >
                                <option value="">{loadingBillingStates ? 'Loading...' : 'Select State'}</option>
                                {billingStates.map((state: any) => (
                                  <option key={state.id} value={state.id}>
                                    {state.name}
                                  </option>
                                ))}
                              </select>
                            </div>

                            {/* City */}
                            <div>
                              <label htmlFor="billing-city" className="block text-sm font-medium text-gray-700 mb-1">
                                City *
                              </label>
                              <select
                                id="billing-city"
                                value={billingCity}
                                onChange={(e) => setBillingCity(e.target.value)}
                                disabled={!billingState || loadingBillingCities}
                                className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                              >
                                <option value="">{loadingBillingCities ? 'Loading...' : 'Select City'}</option>
                                {billingCities.map((city: any) => (
                                  <option key={city.id} value={city.id}>
                                    {city.name}
                                  </option>
                                ))}
                              </select>
                            </div>

                            {/* ZIP/Postal Code */}
                            <div>
                              <label htmlFor="billing-zip" className="block text-sm font-medium text-gray-700 mb-1">
                                ZIP / Postal Code *
                              </label>
                              <input
                                id="billing-zip"
                                type="text"
                                value={billingZip}
                                onChange={(e) => setBillingZip(e.target.value)}
                                className="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary"
                              />
                            </div>
                          </div>
                        )}
                      </div>

                      {/* Payment Methods */}
                      <div className="mb-8">
                        <h3 className="text-base font-medium text-gray-900 mb-4">Payment Method</h3>

                        <div className="space-y-4">
                          {/* Dropshipping Warning */}
                          {hasDropshipping && !isInternational && (
                            <div className="mb-4 p-4 bg-yellow-50 border border-yellow-200 rounded-md">
                              <p className="text-sm text-yellow-800">
                                <strong>{t('Note')}:</strong> {t('Due to dropshipping products in your cart, Cash on Delivery (COD) is the only available payment method.')}
                              </p>
                            </div>
                          )}
                          
                          {/* Dropshipping + International Warning */}
                          {hasDropshipping && isInternational && (
                            <div className="mb-4 p-4 bg-yellow-50 border border-yellow-200 rounded-md">
                              <p className="text-sm text-yellow-800">
                                <strong>{t('Note')}:</strong> {t('Your cart contains dropshipping products with international shipping. Please use an online payment method.')}
                              </p>
                            </div>
                          )}
                          
                          {/* International Shipping Notice */}
                          {isInternational && (
                            <div className="mb-4 p-4 bg-blue-50 border border-blue-200 rounded-md">
                              <p className="text-sm text-blue-800">
                                <strong>{t('Note')}:</strong> {t('For international shipping, only online payment methods are available.')}
                              </p>
                            </div>
                          )}

                          {/* Cash on Delivery - Only for domestic shipping and if enabled */}
                          {!isInternational && (enabledPaymentMethods.cod || Object.keys(enabledPaymentMethods).length === 0) && (
                            <div className="relative bg-white border rounded-md shadow-sm p-4 flex">
                              <div className="flex items-center h-5">
                                <input
                                  id="payment-cod"
                                  name="payment-method"
                                  type="radio"
                                  checked={paymentMethod === 'cod'}
                                  onChange={() => setPaymentMethod('cod')}
                                  disabled={hasDropshipping}
                                  className="h-4 w-4 text-primary focus:ring-primary border-gray-300"
                                />
                              </div>
                              <label htmlFor="payment-cod" className="ml-3 flex flex-col cursor-pointer">
                                <span className="block text-sm font-medium text-gray-900">{t('Cash on Delivery')}</span>
                                <span className="block text-sm text-gray-500">{t('Pay when your order is delivered')}</span>
                              </label>
                            </div>
                          )}

                          {/* WhatsApp Payment Option - Only for domestic and if enabled */}
                          {enabledPaymentMethods.whatsapp && !hasDropshipping && !isInternational && (
                            <div className="relative bg-white border rounded-md shadow-sm p-4 flex">
                              <div className="flex items-center h-5">
                                <input
                                  id="payment-whatsapp"
                                  name="payment-method"
                                  type="radio"
                                  checked={paymentMethod === 'whatsapp'}
                                  onChange={() => setPaymentMethod('whatsapp')}
                                  className="h-4 w-4 text-primary focus:ring-primary border-gray-300"
                                />
                              </div>
                              <label htmlFor="payment-whatsapp" className="ml-3 flex flex-col cursor-pointer">
                                <span className="block text-sm font-medium text-gray-900">WhatsApp</span>
                                <span className="block text-sm text-gray-500">Complete payment via WhatsApp</span>
                              </label>
                            </div>
                          )}

                          {/* Telegram Payment Option - Only for domestic and if enabled */}
                          {enabledPaymentMethods.telegram && !hasDropshipping && !isInternational && (
                            <div className="relative bg-white border rounded-md shadow-sm p-4 flex">
                              <div className="flex items-center h-5">
                                <input
                                  id="payment-telegram"
                                  name="payment-method"
                                  type="radio"
                                  checked={paymentMethod === 'telegram'}
                                  onChange={() => setPaymentMethod('telegram')}
                                  className="h-4 w-4 text-primary focus:ring-primary border-gray-300"
                                />
                              </div>
                              <label htmlFor="payment-telegram" className="ml-3 flex flex-col cursor-pointer">
                                <span className="block text-sm font-medium text-gray-900">Telegram</span>
                                <span className="block text-sm text-gray-500">Complete payment via Telegram</span>
                              </label>
                            </div>
                          )}

                          {/* Dynamic Payment Methods - Show for non-dropshipping OR for international dropshipping (since COD not available internationally) */}
                          {(!hasDropshipping || isInternational) && Object.entries(enabledPaymentMethods || {}).filter(([method]) => !['whatsapp', 'telegram', 'cod'].includes(method)).map(([method, config]: [string, any]) => {
                            const methodNames: Record<string, string> = {
                              stripe: 'Credit Card (Stripe)',
                              paypal: 'PayPal',
                              razorpay: 'Razorpay',
                              paystack: 'Paystack',
                              flutterwave: 'Flutterwave',
                              bank: 'Bank Transfer',
                              mercadopago: 'MercadoPago',
                              paytabs: 'PayTabs',
                              skrill: 'Skrill',
                              coingate: 'CoinGate',
                              payfast: 'PayFast',
                              tap: 'Tap',
                              xendit: 'Xendit',
                              paytr: 'PayTR',
                              mollie: 'Mollie',
                              toyyibpay: 'toyyibPay',
                              cashfree: 'Cashfree',
                              iyzipay: 'Iyzipay',
                              benefit: 'Benefit',
                              ozow: 'Ozow',
                              easebuzz: 'Easebuzz',
                              khalti: 'Khalti',
                              authorizenet: 'Authorize.Net',
                              fedapay: 'FedaPay',
                              payhere: 'PayHere',
                              cinetpay: 'CinetPay',
                              paymentwall: 'PaymentWall'
                            };

                            return (
                              <div key={method} className="relative bg-white border rounded-md shadow-sm p-4 flex">
                                <div className="flex items-center h-5">
                                  <input
                                    id={`payment-${method}`}
                                    name="payment-method"
                                    type="radio"
                                    checked={paymentMethod === method}
                                    onChange={() => setPaymentMethod(method)}
                                    className="h-4 w-4 text-primary focus:ring-primary border-gray-300"
                                  />
                                </div>
                                <label htmlFor={`payment-${method}`} className="ml-3 flex flex-col cursor-pointer">
                                  <span className="block text-sm font-medium text-gray-900">
                                    {methodNames[method] || method.charAt(0).toUpperCase() + method.slice(1)}
                                  </span>
                                  <span className="block text-sm text-gray-500">
                                    Pay securely with {methodNames[method] || method}
                                  </span>
                                </label>
                              </div>
                            );
                          })}

                          {/* No online payment methods warning for international */}
                          {isInternational && Object.entries(enabledPaymentMethods || {}).filter(([method]) => !['whatsapp', 'telegram', 'cod'].includes(method)).length === 0 && (
                            <div className="p-4 bg-red-50 border border-red-200 rounded-md">
                              <p className="text-sm text-red-800">
                                <strong>{t('Warning')}:</strong> {t('No online payment methods are configured for this store. Please contact the store owner.')}
                              </p>
                            </div>
                          )}
                        </div>
                      </div>

                      {/* WhatsApp Number Input */}
                      {paymentMethod === 'whatsapp' && (
                        <div className="mb-8">
                          <h3 className="text-base font-medium text-gray-900 mb-4">WhatsApp Details</h3>

                          <div className="space-y-4">
                            <div>
                              <label htmlFor="whatsapp-number" className="block text-sm font-medium text-gray-700 mb-1">
                                WhatsApp Number *
                              </label>
                              <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                  <Phone className="h-5 w-5 text-gray-400" />
                                </div>
                                <input
                                  id="whatsapp-number"
                                  type="tel"
                                  value={whatsappNumber}
                                  onChange={handleWhatsAppNumberChange}
                                  placeholder="+1234567890"
                                  className={`block w-full pl-10 pr-3 py-2 border ${paymentErrors.whatsappNumber ? 'border-red-500' : 'border-gray-300'
                                    } rounded-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary`}
                                />
                              </div>
                              {paymentErrors.whatsappNumber && (
                                <p className="mt-1 text-sm text-red-600">{paymentErrors.whatsappNumber}</p>
                              )}
                              <p className="mt-1 text-sm text-gray-500">
                                Enter your WhatsApp number with country code (e.g., +1234567890)
                              </p>
                            </div>
                          </div>
                        </div>
                      )}

                      {/* General Payment Errors */}
                      {paymentErrors.general && (
                        <div className="mb-8">
                          <div className="p-3 text-sm text-red-600 bg-red-50 border border-red-200 rounded-md">
                            {paymentErrors.general}
                          </div>
                        </div>
                      )}

                      <div className="mt-8 flex justify-between">
                        <button
                          type="button"
                          onClick={() => setCurrentStep('review')}
                          className="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary"
                        >
                          Back to Review
                        </button>
                        <button
                          type="button"
                          onClick={(e) => {
                            e.preventDefault();
                            handlePlaceOrder();
                          }}
                          className="inline-flex items-center px-6 py-3 border border-transparent rounded-md shadow-sm text-base font-medium text-white bg-primary hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary"
                        >
                          Place Order
                          <ChevronRight className="ml-2 h-5 w-5" />
                        </button>
                      </div>
                    </form>
                  </div>
                )}

                {/* Review Step */}
                {currentStep === 'review' && (
                  <div className="bg-white rounded-lg shadow-md overflow-hidden">
                    <div className="p-6 border-b border-gray-200">
                      <h2 className="text-lg font-medium text-gray-900">Review Your Order</h2>
                      <p className="mt-1 text-sm text-gray-500">
                        Please review your order details before placing your order.
                      </p>
                    </div>

                    <div className="p-6">
                      {/* Order Items */}
                      <div className="mb-8">
                        <h3 className="text-base font-medium text-gray-900 mb-4">Order Items</h3>

                        <div className="overflow-hidden border border-gray-200 rounded-md">
                          <table className="min-w-full divide-y divide-gray-200">
                            <thead className="bg-gray-50">
                              <tr>
                                <th scope="col" className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                  Product
                                </th>
                                <th scope="col" className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                  Price
                                </th>
                                <th scope="col" className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                  Quantity
                                </th>
                                <th scope="col" className="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">
                                  Total
                                </th>
                              </tr>
                            </thead>
                            <tbody className="bg-white divide-y divide-gray-200">
                              {cartItems && cartItems.length > 0 ? cartItems.map((item: any) => {
                                const itemPrice = item?.sale_price || item?.price || 0;
                                const itemTotal = (itemPrice || 0) * (item?.quantity || 0);

                                return (
                                  <tr key={item.id}>
                                    <td className="px-6 py-4 whitespace-nowrap">
                                      <div className="flex items-center">
                                        <div className="h-10 w-10 flex-shrink-0">
                                          <img
                                            className="h-10 w-10 rounded-md object-cover"
                                            src={item.cover_image ? getImageUrl(item.cover_image) : `https://placehold.co/600x600?text=${encodeURIComponent(item.name)}`}
                                            alt={item.name}
                                            onError={(e) => {
                                              (e.target as HTMLImageElement).src = `https://placehold.co/600x600?text=${encodeURIComponent(item.name)}`;
                                            }}
                                          />
                                        </div>
                                        <div className="ml-4">
                                          <div className="text-sm font-medium text-gray-900">{item.name}</div>
                                        </div>
                                      </div>
                                    </td>
                                    <td className="px-6 py-4 whitespace-nowrap text-right text-sm text-gray-500">
                                      {formatCurrency(itemPrice, storeSettings, currencies)}
                                    </td>
                                    <td className="px-6 py-4 whitespace-nowrap text-right text-sm text-gray-500">
                                      {item.quantity}
                                    </td>
                                    <td className="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                      {formatCurrency(itemTotal, storeSettings, currencies)}
                                    </td>
                                  </tr>
                                );
                              }) : (
                                <tr>
                                  <td colSpan={4} className="px-6 py-4 text-center text-sm text-gray-500">
                                    No items in cart
                                  </td>
                                </tr>
                              )}
                            </tbody>
                          </table>
                        </div>
                      </div>

                      {/* Shipping Information */}
                      <div className="mb-8">
                        <h3 className="text-base font-medium text-gray-900 mb-4">Shipping Information</h3>

                        <div className="bg-gray-50 rounded-md p-4">
                          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                              <p className="text-sm font-medium text-gray-500">Contact Information</p>
                              <p className="text-sm text-gray-900 mt-1">{shippingFirstName} {shippingLastName}</p>
                              <p className="text-sm text-gray-900">{shippingEmail}</p>
                              <p className="text-sm text-gray-900">{shippingPhone}</p>
                            </div>
                            <div>
                              <p className="text-sm font-medium text-gray-500">Shipping Address</p>
                              <p className="text-sm text-gray-900 mt-1">{shippingStreet}</p>
                              <p className="text-sm text-gray-900">{selectedCityName || shippingCity || ''}, {selectedStateName || shippingState || ''} {shippingZip || ''}</p>
                              <p className="text-sm text-gray-900">{selectedCountryName || shippingCountry || ''}</p>
                            </div>
                          </div>
                          <div className="mt-4 pt-4 border-t border-gray-200">
                            <p className="text-sm font-medium text-gray-500">Shipping Method</p>
                            <p className="text-sm text-gray-900 mt-1">
                              {selectedSideupOption
                                ? `${selectedSideupOption?.courier_name || ''}${
                                  selectedSideupOption?.estimated_days
                                    ? ` (${t('Estimated delivery')}: ${selectedSideupOption.estimated_days} ${selectedSideupOption.estimated_days === '1' ? t('day') : t('days')})`
                                    : ''
                                  }`
                                : selectedShipping
                                  ? `${selectedShipping?.name || ''} (${selectedShipping?.delivery_time || 'Standard delivery'})`
                                  : 'No shipping method selected'}
                            </p>
                          </div>
                        </div>
                      </div>

                      {/* Payment Information */}
                      <div className="mb-8">
                        <h3 className="text-base font-medium text-gray-900 mb-4">Payment Information</h3>

                        <div className="bg-gray-50 rounded-md p-4">
                          <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                              <p className="text-sm font-medium text-gray-500">Payment Method</p>
                              <p className="text-sm text-gray-900 mt-1">
                                {paymentMethod === 'cod' && t('Cash on Delivery')}
                                {paymentMethod === 'whatsapp' && `WhatsApp Payment (${whatsappNumber})`}
                                {paymentMethod === 'telegram' && 'Telegram Payment'}
                                {!['cod', 'whatsapp', 'telegram'].includes(paymentMethod) && (
                                  paymentMethod === 'stripe' ? t('Credit Card (Stripe)') :
                                  paymentMethod === 'paypal' ? 'PayPal' :
                                  paymentMethod === 'razorpay' ? 'Razorpay' :
                                  paymentMethod === 'bank' ? t('Bank Transfer') :
                                  paymentMethod.charAt(0).toUpperCase() + paymentMethod.slice(1).replace(/_/g, ' ')
                                )}
                              </p>
                            </div>
                            <div>
                              <p className="text-sm font-medium text-gray-500">Billing Address</p>
                              <p className="text-sm text-gray-900 mt-1">
                                {sameAsShipping ? (
                                  <>
                                    {shippingFirstName} {shippingLastName}<br />
                                    {shippingStreet}<br />
                                    {selectedCityName || billingCity || ''}, {selectedStateName || billingState || ''} {billingZip || ''}<br />
                                    {selectedCountryName || billingCountry || ''}
                                  </>
                                ) : (
                                  <>
                                    {billingFirstName} {billingLastName}<br />
                                    {billingStreet}<br />
                                    {billingCity}, {billingState} {billingZip}<br />
                                    {billingCountry}
                                  </>
                                )}
                              </p>
                            </div>
                          </div>
                        </div>
                      </div>

                      {/* Order Notes */}
                      {orderNotes && (
                        <div className="mb-8">
                          <h3 className="text-base font-medium text-gray-900 mb-4">Order Notes</h3>

                          <div className="bg-gray-50 rounded-md p-4">
                            <p className="text-sm text-gray-900">{orderNotes}</p>
                          </div>
                        </div>
                      )}

                      <div className="mt-8 flex justify-between">
                        <button
                          type="button"
                          onClick={() => setCurrentStep('shipping')}
                          className="inline-flex items-center px-4 py-2 border border-gray-300 shadow-sm text-sm font-medium rounded-md text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary"
                        >
                          Back to Shipping
                        </button>
                        <button
                          type="button"
                          onClick={() => setCurrentStep('payment')}
                          className="inline-flex items-center px-6 py-3 border border-transparent rounded-md shadow-sm text-base font-medium text-white bg-primary hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary"
                        >
                          Continue to Payment
                          <ChevronRight className="ml-2 h-5 w-5" />
                        </button>
                      </div>
                    </div>
                  </div>
                )}
              </div>

              {/* Order Summary */}
              <div>
                <div className="bg-gray-50 rounded-lg shadow-md p-6 sticky top-6">
                  <h2 className="text-lg font-medium text-gray-900 mb-6">Order Summary</h2>

                  {/* Order Items */}
                  <div className="flow-root">
                    <ul className="-my-4 divide-y divide-gray-200">
                      {cartItems.map((item) => {
                        const itemPrice = item.sale_price || item.price;

                        return (
                          <li key={item.id} className="py-4 flex">
                            <div className="h-16 w-16 flex-shrink-0 overflow-hidden rounded-md border border-gray-200">
                              <img
                                src={item.cover_image ? getImageUrl(item.cover_image) : `https://placehold.co/600x600?text=${encodeURIComponent(item.name)}`}
                                alt={item.name}
                                className="h-full w-full object-cover object-center"
                                onError={(e) => {
                                  (e.target as HTMLImageElement).src = `https://placehold.co/600x600?text=${encodeURIComponent(item.name)}`;
                                }}
                              />
                            </div>
                            <div className="ml-4 flex flex-1 flex-col">
                              <div>
                                <div className="flex justify-between text-sm font-medium text-gray-900">
                                  <h3 className="line-clamp-1">{item.name}</h3>
                                  <p className="ml-4">{formatCurrency(parseFloat(itemPrice) * item.quantity, storeSettings, currencies)}</p>
                                </div>
                                <p className="mt-1 text-sm text-gray-500">Qty {item.quantity}</p>
                              </div>
                            </div>
                          </li>
                        );
                      })}
                    </ul>
                  </div>

                  {/* Coupon Code */}
                  <div className="mt-6 border-t border-gray-200 pt-6">
                    <div className="flex flex-col space-y-2">
                      <label htmlFor="coupon" className="text-sm font-medium text-gray-700">Coupon Code</label>
                      <div className="flex">
                        <input
                          type="text"
                          id="coupon"
                          name="coupon"
                          value={couponCode}
                          onChange={(e) => setCouponCode(e.target.value)}
                          placeholder="Enter coupon code"
                          className="flex-grow px-3 py-2 border border-gray-300 rounded-l-md shadow-sm focus:outline-none focus:ring-primary focus:border-primary text-sm"
                          disabled={couponApplied}
                        />
                        <button
                          type="button"
                          onClick={async () => {
                            if (couponApplied) {
                              setCouponApplied(false);
                              setCouponCode('');
                              setCouponDiscount(0);
                              setApiTotal(null);
                            } else if (couponCode) {
                              try {
                                const response = await fetch(route('api.coupon.validate'), {
                                  method: 'POST',
                                  headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                                  },
                                  body: JSON.stringify({
                                    store_id: store.id,
                                    coupon_code: couponCode,
                                    shipping_method_id: selectedShippingId || null,
                                  }),
                                });

                                const data = await response.json();

                                if (data.valid) {
                                  setCouponApplied(true);
                                  setCouponDiscount(data.discount);
                                  setApiTotal(data.new_total);
                                  alert(data.message);
                                } else {
                                  alert(data.message);
                                }
                              } catch (error) {
                                alert('Error validating coupon. Please try again.');
                              }
                            } else {
                              alert('Please enter a coupon code');
                            }
                          }}
                          className={`px-4 py-2 ${couponApplied ? 'bg-red-600' : 'bg-primary'} text-white rounded-r-md hover:${couponApplied ? 'bg-red-700' : 'bg-primary-700'} focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary text-sm font-medium`}
                        >
                          {couponApplied ? 'Remove' : 'Apply'}
                        </button>
                      </div>
                      {couponApplied && (
                        <p className="text-sm text-green-600">Coupon applied successfully!</p>
                      )}
                    </div>
                  </div>

                  {/* Price Summary */}
                  <div className="mt-6 space-y-4">
                    <div className="flex justify-between text-sm text-gray-600">
                      <p>Subtotal</p>
                      <p>{formatCurrency(updatedCartSummary.subtotal, storeSettings, currencies)}</p>
                    </div>

                    {updatedCartSummary.discount > 0 && (
                      <div className="flex justify-between text-sm text-green-600">
                        <p>Discount</p>
                        <p>-{formatCurrency(updatedCartSummary.discount, storeSettings, currencies)}</p>
                      </div>
                    )}

                    <div className="flex justify-between text-sm text-gray-600">
                      <p>Shipping {selectedSideupOption && <span className="text-xs text-gray-400">({selectedSideupOption.courier_name})</span>}</p>
                      <p>{(selectedShippingId || selectedCourierIndex !== null) ? formatCurrency(updatedCartSummary.shipping, storeSettings, currencies) : 'Select method'}</p>
                    </div>

                    <div className="flex justify-between text-sm text-gray-600">
                      <p>Tax</p>
                      <p>{formatCurrency(updatedCartSummary.tax, storeSettings, currencies)}</p>
                    </div>

                    <div className="flex justify-between text-base font-medium text-gray-900 pt-4 border-gray-200">
                      <p>Total</p>
                      <p>{formatCurrency(updatedCartSummary.total, storeSettings, currencies)}</p>
                    </div>
                  </div>

                  {/* Secure Checkout */}
                  <div className="mt-6 flex items-center justify-center">
                    <Lock className="h-4 w-4 text-gray-500 mr-1" />
                    <p className="text-xs text-gray-500">Secure Checkout</p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </StoreLayout>
    </>
  );
}