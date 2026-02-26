import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useState, useEffect } from 'react';
import { Save } from 'lucide-react';
import { SettingsSection } from '@/components/settings-section';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import { toast } from '@/components/custom-toast';

interface ChatGptSettingsProps {
  settings?: Record<string, string>;
}

export default function ChatGptSettings({ settings = {} }: ChatGptSettingsProps) {
  const { t } = useTranslation();
  const pageProps = usePage().props as any;
  
  // Default settings
  const defaultSettings = {
    chatgptKey: '',
    chatgptToken: '',
    chatgptModel: 'gpt-3.5-turbo',
    geminiKey: ''
  };
  
  // Combine settings from props and page props
  const settingsData = Object.keys(settings).length > 0 
    ? settings 
    : (pageProps.settings || {});
  
  // Initialize state with merged settings
  const [chatgptSettings, setChatgptSettings] = useState(() => ({
    chatgptKey: settingsData.chatgptKey || defaultSettings.chatgptKey,
    chatgptToken: settingsData.chatgptToken || defaultSettings.chatgptToken,
    chatgptModel: settingsData.chatgptModel || defaultSettings.chatgptModel,
    geminiKey: settingsData.geminiKey || defaultSettings.geminiKey
  }));
  
  // Update state when settings change
  useEffect(() => {
    if (Object.keys(settingsData).length > 0) {
      const mergedSettings = Object.keys(defaultSettings).reduce((acc, key) => {
        acc[key] = settingsData[key] || defaultSettings[key];
        return acc;
      }, {} as Record<string, string>);
      
      setChatgptSettings(prevSettings => ({
        ...prevSettings,
        ...mergedSettings
      }));
    }
  }, [settingsData]);

  // Handle form changes
  const handleSettingsChange = (field: string, value: string) => {
    setChatgptSettings(prev => ({
      ...prev,
      [field]: value
    }));
  };

  // Handle form submission
  const submitChatgptSettings = (e: React.FormEvent) => {
    e.preventDefault();
    
    router.post(route('settings.chatgpt.update'), chatgptSettings, {
      preserveScroll: true,
      onSuccess: () => {
        toast.success(t('Chat GPT settings updated successfully.'));
      },
      onError: (errors) => {
        const errorMessage = errors.error || Object.values(errors).join(', ') || t('Failed to update Chat GPT settings');
        toast.error(errorMessage);
      }
    });
  };

  return (
    <SettingsSection
      title={t("AI Settings")}
      description={t("Configure AI integration settings (Gemini recommended, OpenAI as fallback)")}
      action={
        <Button type="submit" form="chatgpt-settings-form" size="sm">
          <Save className="h-4 w-4 mr-2" />
          {t("Save Changes")}
        </Button>
      }
    >
      <form id="chatgpt-settings-form" onSubmit={submitChatgptSettings} className="space-y-6">
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div className="grid gap-2">
            <Label htmlFor="geminiKey">{t("Gemini API Key")} <span className="text-green-600">*</span></Label>
            <Input
              id="geminiKey"
              type="password"
              value={chatgptSettings.geminiKey}
              onChange={(e) => handleSettingsChange('geminiKey', e.target.value)}
              placeholder={t("Enter your Google Gemini API key")}
            />
            <p className="text-xs text-muted-foreground">
              {t("Recommended: Google Gemini API key for text and image generation. Get it from https://aistudio.google.com/app/apikey")}
            </p>
          </div>

          <div className="grid gap-2">
            <Label htmlFor="chatgptKey">{t("OpenAI API Key")} <span className="text-gray-400">(Fallback)</span></Label>
            <Input
              id="chatgptKey"
              type="password"
              value={chatgptSettings.chatgptKey}
              onChange={(e) => handleSettingsChange('chatgptKey', e.target.value)}
              placeholder={t("Enter your OpenAI API key (optional)")}
            />
            <p className="text-xs text-muted-foreground">
              {t("Optional: OpenAI API key as fallback if Gemini is not available")}
            </p>
          </div>

          <div className="grid gap-2">
            <Label htmlFor="chatgptToken">{t("Chat GPT Token")}</Label>
            <Input
              id="chatgptToken"
              type="password"
              value={chatgptSettings.chatgptToken}
              onChange={(e) => handleSettingsChange('chatgptToken', e.target.value)}
              placeholder={t("Enter your OpenAI Token")}
            />
            <p className="text-xs text-muted-foreground">
              {t("Your OpenAI API Token (optional)")}
            </p>
          </div>

          <div className="grid gap-2">
            <Label htmlFor="chatgptModel">{t("Chat GPT Model Name")}</Label>
            <Select 
              value={chatgptSettings.chatgptModel} 
              onValueChange={(value) => handleSettingsChange('chatgptModel', value)}
            >
              <SelectTrigger>
                <SelectValue placeholder={t("Select Chat GPT model")} />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="gpt-3.5-turbo">GPT-3.5 Turbo</SelectItem>
                <SelectItem value="gpt-3.5-turbo-16k">GPT-3.5 Turbo 16K</SelectItem>
                <SelectItem value="gpt-4">GPT-4</SelectItem>
                <SelectItem value="gpt-4-turbo">GPT-4 Turbo</SelectItem>
                <SelectItem value="gpt-4o">GPT-4o</SelectItem>
                <SelectItem value="gpt-4o-mini">GPT-4o Mini</SelectItem>
              </SelectContent>
            </Select>
            <p className="text-xs text-muted-foreground">
              {t("OpenAI model to use for text generation")}
            </p>
          </div>

          <div className="grid gap-2">
            <Label htmlFor="geminiKey">{t("Gemini API Key")}</Label>
            <Input
              id="geminiKey"
              type="password"
              value={chatgptSettings.geminiKey}
              onChange={(e) => handleSettingsChange('geminiKey', e.target.value)}
              placeholder={t("Enter your Google Gemini API key")}
            />
            <p className="text-xs text-muted-foreground">
              {t("Google Gemini API key for image generation (recommended). Get it from https://aistudio.google.com/app/apikey")}
            </p>
          </div>
        </div>
      </form>
    </SettingsSection>
  );
}