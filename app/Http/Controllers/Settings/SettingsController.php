<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Models\Currency;
use App\Models\PaymentSetting;
use App\Models\Webhook;

class SettingsController extends Controller
{
    /**
     * Display the main settings page.
     *
     * @return \Inertia\Response
     */
    public function index()
    {
        $user = auth()->user();
        $storeId = $user->type === 'company' ? getCurrentStoreId($user) : null;
        
        // Get system settings - store-specific for company users
        if ($storeId) {
            // For company users, get store-specific settings with fallback to global
            $systemSettings = Setting::getUserSettings($user->id, $storeId);
            
            // If no store-specific settings exist, fall back to global settings
            if (empty($systemSettings)) {
                $globalSettings = settings();
                $systemSettings = $globalSettings;
            } else {
                // Merge with global settings for missing keys
                $globalSettings = settings();
                $systemSettings = array_merge($globalSettings, $systemSettings);
            }
        } else {
            // For superadmin/admin, use global settings
            $systemSettings = settings();
        }
        
        // Set default values from .env if not set in database
        if (empty($systemSettings['chatgptKey']) && env('OPENAI_API_KEY')) {
            $systemSettings['chatgptKey'] = env('OPENAI_API_KEY');
        }
        if (empty($systemSettings['chatgptModel']) && env('OPENAI_MODEL')) {
            $systemSettings['chatgptModel'] = env('OPENAI_MODEL', 'gpt-4o-mini');
        }
        if (empty($systemSettings['geminiKey']) && env('GEMINI_API_KEY')) {
            $systemSettings['geminiKey'] = env('GEMINI_API_KEY');
        }
        
        // Set default Sideup settings from .env if not set in database
        if (empty($systemSettings['sideupBaseUrl']) && env('SIDEUP_BASE_URL')) {
            $systemSettings['sideupBaseUrl'] = env('SIDEUP_BASE_URL');
        }
        if (empty($systemSettings['sideupPricingServiceUrl']) && env('SIDEUP_PRICING_SERVICE_URL')) {
            $systemSettings['sideupPricingServiceUrl'] = env('SIDEUP_PRICING_SERVICE_URL');
        }
        if (empty($systemSettings['sideupTenant']) && env('SIDEUP_TENANT')) {
            $systemSettings['sideupTenant'] = env('SIDEUP_TENANT', 'eg');
        }
        if (empty($systemSettings['sideupUsername']) && env('SIDEUP_USERNAME')) {
            $systemSettings['sideupUsername'] = env('SIDEUP_USERNAME');
        }
        if (empty($systemSettings['sideupPassword']) && env('SIDEUP_PASSWORD')) {
            $systemSettings['sideupPassword'] = env('SIDEUP_PASSWORD');
        }
        
        $currencies = Currency::all();
        $paymentSettings = PaymentSetting::getUserSettings($user->id, $storeId);
        $webhooks = Webhook::where('user_id', $user->id)->get();
        
        // WhatsApp and Telegram settings are now included in paymentSettings
        if ($user->type === 'company' && $storeId) {
            // Convert \n to actual line breaks for message templates
            if (isset($paymentSettings['messaging_message_template'])) {
                $paymentSettings['messaging_message_template'] = str_replace('\\n', "\n", $paymentSettings['messaging_message_template']);
            }
            if (isset($paymentSettings['messaging_item_template'])) {
                $paymentSettings['messaging_item_template'] = str_replace('\\n', "\n", $paymentSettings['messaging_item_template']);
                $paymentSettings['whatsapp_item_variable'] = $paymentSettings['messaging_item_template'];
            }
        }
        
        // Get WhatsApp settings and variables for company users from PaymentSetting
        $whatsappVariables = ['orderVariables' => [], 'itemVariables' => []];
        $whatsappSettings = [];
        if ($user->type === 'company' && $storeId) {
            $whatsappKeys = ['messaging_order_variables', 'messaging_item_variables', 'is_whatsapp_enabled', 'whatsapp_phone_number', 'messaging_message_template', 'messaging_item_template'];
            $settings = PaymentSetting::where('user_id', $user->id)
                ->where('store_id', $storeId)
                ->whereIn('key', $whatsappKeys)
                ->get()
                ->keyBy('key');
            
            $whatsappVariables = [
                'orderVariables' => isset($settings['messaging_order_variables']) ? json_decode($settings['messaging_order_variables']->value, true) : [],
                'itemVariables' => isset($settings['messaging_item_variables']) ? json_decode($settings['messaging_item_variables']->value, true) : []
            ];
            
            $whatsappSettings = [
                'is_whatsapp_enabled' => $settings['is_whatsapp_enabled']->value ?? '0',
                'whatsapp_phone_number' => $settings['whatsapp_phone_number']->value ?? '',
                'messaging_message_template' => $settings['messaging_message_template']->value ?? '',
                'messaging_item_template' => $settings['messaging_item_template']->value ?? ''
            ];
        }
        
        
        // Get store settings for SideUp
        $storeSettings = [
            'enable_sideup_shipping' => false,
            'sideup_allowed_couriers' => [],
            'sideup_default_zone' => null,
            'sideup_default_pickup_location' => null,
        ];
        
        // Try to get store from storeId first
        $store = null;
        if ($storeId) {
            $store = \App\Models\Store::find($storeId);
        }
        
        // If no store found via storeId, try to get user's store directly
        if (!$store && $user->store) {
            $store = $user->store;
        }
        
        // If still no store, try to find by user_id
        if (!$store) {
            $store = \App\Models\Store::where('user_id', $user->id)->first();
        }
        
        if ($store) {
            $storeSettings = [
                'enable_sideup_shipping' => (bool) $store->enable_sideup_shipping,
                'sideup_allowed_couriers' => is_array($store->sideup_allowed_couriers) ? $store->sideup_allowed_couriers : [],
                'sideup_default_zone' => $store->sideup_default_zone,
                'sideup_default_pickup_location' => $store->sideup_default_pickup_location,
            ];
            \Log::info('Store settings loaded for store: ' . $store->id, $storeSettings);
        } else {
            \Log::warning('No store found for user: ' . $user->id . ', type: ' . $user->type);
        }
        
        return Inertia::render('settings/index', [
            'systemSettings' => $systemSettings,
            'storeSettings' => $storeSettings,
            'settings' => $systemSettings, // For helper functions
            'cacheSize' => getCacheSize(),
            'currencies' => $currencies,
            'timezones' => config('timezones'),
            'dateFormats' => config('dateformat'),
            'timeFormats' => config('timeformat'),
            'paymentSettings' => $paymentSettings,
            'webhooks' => $webhooks,
            'whatsappVariables' => $whatsappVariables,
            'whatsappSettings' => $whatsappSettings,
        ]);
    }
}