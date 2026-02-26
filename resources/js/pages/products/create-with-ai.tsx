import React, { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { ArrowLeft, Save, Sparkles, Loader2, Edit2, CheckCircle2 } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Button } from '@/components/ui/button';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import MediaPicker from '@/components/MediaPicker';
import { toast } from '@/components/custom-toast';
import { Badge } from '@/components/ui/badge';
import { Separator } from '@/components/ui/separator';

interface Category {
  id: number;
  name: string;
}

interface Store {
  id: number;
  name: string;
}

interface Plan {
  id: number;
  enable_ai_product_creator: boolean;
}

export default function CreateProductWithAI() {
  const { t } = useTranslation();
  const { store, plan, categories } = usePage().props as any;

  // Step 1: Basic Information
  const [basicInfo, setBasicInfo] = useState({
    name: '',
    category_id: '',
    price: '',
    simple_description: '',
    cover_image: '',
    language: 'ar',
  });

  // Step 2: AI Generated Content
  const [aiContent, setAiContent] = useState<{
    title: string;
    description: string;
    details: string;
    features: string[];
    seo_description: string;
    specifications: string;
    generated_images?: string[];
  } | null>(null);

  const [isGenerating, setIsGenerating] = useState(false);
  const [currentStep, setCurrentStep] = useState<'input' | 'preview'>('input');
  const [editingField, setEditingField] = useState<string | null>(null);

  const handleBasicInfoChange = (field: string, value: any) => {
    setBasicInfo(prev => ({ ...prev, [field]: value }));
  };

  const handleGenerate = async () => {
    if (!basicInfo.simple_description && !basicInfo.name) {
      toast.error('الرجاء إدخال اسم المنتج أو وصف بسيط على الأقل');
      return;
    }

    setIsGenerating(true);
    try {
      const response = await fetch(route('products.generate-with-ai'), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        body: JSON.stringify({
          name: basicInfo.name,
          category_id: basicInfo.category_id || null,
          price: basicInfo.price || null,
          simple_description: basicInfo.simple_description,
          language: basicInfo.language,
          cover_image: basicInfo.cover_image || null,
        })
      });

      let data;
      try {
        data = await response.json();
      } catch (jsonError) {
        // If JSON parsing fails, it might be a timeout or server error
        if (!response.ok) {
          toast.error(`فشل في توليد المحتوى (خطأ ${response.status}). الرجاء المحاولة مرة أخرى.`);
        } else {
          toast.error('حدث خطأ أثناء معالجة الاستجابة. الرجاء المحاولة مرة أخرى.');
        }
        console.error('JSON parsing error:', jsonError);
        return;
      }

      if (!response.ok) {
        let errorMessage = data.message || `فشل في توليد المحتوى (خطأ ${response.status})`;
        
        // Check if it's a timeout error
        if (response.status === 504 || 
            response.status === 408 ||
            errorMessage.includes('timeout') ||
            errorMessage.includes('انتهت مهلة') ||
            errorMessage.includes('execution time')) {
          errorMessage = 'انتهت مهلة الطلب. الرجاء المحاولة مرة أخرى. قد يستغرق توليد المحتوى بعض الوقت.';
        }
        // Check if it's a rate limit error
        else if (response.status === 429 || 
            errorMessage.includes('تم تجاوز الحد المسموح') ||
            errorMessage.includes('rate limit') ||
            errorMessage.includes('quota')) {
          errorMessage = 'تم تجاوز الحد المسموح. الرجاء المحاولة مرة أخرى بعد دقيقة.';
        }
        
        toast.error(errorMessage);
        console.error('Generation error:', data);
        return;
      }

      if (data.success && data.data) {
        setAiContent({
          title: data.data.title || '',
          description: data.data.description || '',
          details: data.data.details || '',
          features: Array.isArray(data.data.features) ? data.data.features : [],
          seo_description: data.data.seo_description || '',
          specifications: data.data.specifications || '',
          generated_images: Array.isArray(data.generated_images) ? data.generated_images : [],
        });
        setCurrentStep('preview');
        toast.success('تم توليد المحتوى بنجاح!');

        // Generate images if cover image is provided
        if (basicInfo.cover_image) {
          handleGenerateImages();
        }
      } else {
        let errorMessage = data.message || 'فشل في توليد المحتوى';
        
        // Check if it's a rate limit error
        if (errorMessage.includes('تم تجاوز الحد المسموح') ||
            errorMessage.includes('rate limit') ||
            errorMessage.includes('quota')) {
          errorMessage = 'تم تجاوز الحد المسموح. الرجاء المحاولة مرة أخرى بعد دقيقة.';
        }
        
        toast.error(errorMessage);
        console.error('Generation error:', data);
      }
    } catch (error: any) {
      let errorMessage = 'حدث خطأ أثناء توليد المحتوى';
      
      // Check for network/timeout errors
      if (error.name === 'TypeError' && error.message.includes('fetch')) {
        errorMessage = 'فشل الاتصال بالخادم. الرجاء التحقق من الاتصال بالإنترنت والمحاولة مرة أخرى.';
      } else if (error.message) {
        if (error.message.includes('timeout') || error.message.includes('انتهت مهلة')) {
          errorMessage = 'انتهت مهلة الطلب. الرجاء المحاولة مرة أخرى. قد يستغرق توليد المحتوى بعض الوقت.';
        } else {
          errorMessage = `حدث خطأ أثناء توليد المحتوى: ${error.message}`;
        }
      }
      
      toast.error(errorMessage);
      console.error('Generation error:', error);
    } finally {
      setIsGenerating(false);
    }
  };

  const handleGenerateImages = async () => {
    if (!basicInfo.cover_image) {
      toast.error('الرجاء رفع صورة أولاً');
      return;
    }

    setIsGenerating(true);
    toast.info('جاري توليد الصور... قد يستغرق هذا بعض الوقت (حتى دقيقتين). يرجى الانتظار...');
    try {
      // Create AbortController for timeout handling
      const controller = new AbortController();
      const timeoutId = setTimeout(() => controller.abort(), 180000); // 3 minutes timeout

      const response = await fetch(route('products.generate-images'), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        },
        body: JSON.stringify({
          cover_image: basicInfo.cover_image,
        }),
        signal: controller.signal
      });

      clearTimeout(timeoutId);

      // Check if response is JSON before parsing
      const contentType = response.headers.get('content-type');
      let data;
      
      if (contentType && contentType.includes('application/json')) {
        try {
          data = await response.json();
        } catch (jsonError) {
          // If JSON parsing fails, it might be an HTML error page
          const text = await response.text();
          console.error('Failed to parse JSON response:', text.substring(0, 200));
          throw new Error('استجابة غير صحيحة من الخادم. الرجاء المحاولة مرة أخرى.');
        }
      } else {
        // Response is not JSON (probably HTML error page)
        const text = await response.text();
        console.error('Non-JSON response received:', text.substring(0, 200));
        throw new Error('استجابة غير صحيحة من الخادم. الرجاء المحاولة مرة أخرى.');
      }

      if (data.success && data.generated_images && data.generated_images.length > 0) {
        setAiContent(prev => {
          if (!prev) return null;
          return {
            ...prev,
            generated_images: Array.isArray(data.generated_images) ? data.generated_images : [],
          };
        });
        toast.success(`تم توليد ${data.generated_images.length} صورة بنجاح!`);
      } else {
        let errorMessage = data.message || 'فشل في توليد الصور. قد يكون بسبب حدود المعدل. حاول مرة أخرى بعد قليل.';
        
        // Check if it's a timeout error
        if (response.status === 504 || 
            response.status === 408 ||
            errorMessage.includes('timeout') ||
            errorMessage.includes('انتهت مهلة') ||
            errorMessage.includes('execution time')) {
          errorMessage = 'انتهت مهلة الطلب. توليد الصور يستغرق وقتاً طويلاً. الرجاء المحاولة مرة أخرى أو تقليل عدد الصور المطلوبة.';
        }
        // Check if it's a rate limit error
        else if (response.status === 429 || 
            errorMessage.includes('تم تجاوز الحد المسموح') ||
            errorMessage.includes('rate limit') ||
            errorMessage.includes('quota')) {
          errorMessage = 'تم تجاوز الحد المسموح. الرجاء المحاولة مرة أخرى بعد دقيقة.';
        }
        
        toast.error(errorMessage);
        console.error('Image generation error:', data);
      }
    } catch (error: any) {
      let errorMessage = 'حدث خطأ أثناء توليد الصور';
      
      // Check for abort/timeout errors
      if (error.name === 'AbortError' || error.message.includes('aborted')) {
        errorMessage = 'انتهت مهلة الطلب. توليد الصور يستغرق وقتاً طويلاً. الرجاء المحاولة مرة أخرى.';
      } else if (error.name === 'TypeError' && error.message.includes('fetch')) {
        errorMessage = 'فشل الاتصال بالخادم. الرجاء التحقق من الاتصال بالإنترنت والمحاولة مرة أخرى.';
      } else if (error.message) {
        if (error.message.includes('timeout') || error.message.includes('انتهت مهلة')) {
          errorMessage = 'انتهت مهلة الطلب. توليد الصور يستغرق وقتاً طويلاً. الرجاء المحاولة مرة أخرى.';
        } else {
          errorMessage = `حدث خطأ أثناء توليد الصور: ${error.message}`;
        }
      }
      
      toast.error(errorMessage);
      console.error('Image generation error:', error);
    } finally {
      setIsGenerating(false);
    }
  };

  const handleSaveProduct = () => {
    if (!aiContent || !aiContent.title) {
      toast.error('الرجاء توليد المحتوى أولاً');
      return;
    }

    if (!basicInfo.price) {
      toast.error('الرجاء إدخال السعر');
      return;
    }

    // Combine original image with generated images
    const allImages = [];
    if (basicInfo.cover_image) {
      allImages.push(basicInfo.cover_image);
    }
    if (aiContent.generated_images && aiContent.generated_images.length > 0) {
      allImages.push(...aiContent.generated_images);
    }

    const productData = {
      name: aiContent.title,
      description: aiContent.description,
      details: aiContent.details,
      specifications: aiContent.specifications,
      price: parseFloat(basicInfo.price),
      stock: 0,
      cover_image: basicInfo.cover_image || (allImages.length > 0 ? allImages[0] : ''),
      images: allImages.length > 1 ? allImages.slice(1).join(',') : null,
      category_id: basicInfo.category_id || null,
      is_active: true,
      features: aiContent.features,
      seo_description: aiContent.seo_description,
    };

    router.post(route('products.store-with-ai'), productData, {
      onSuccess: () => {
        toast.success('تم إنشاء المنتج بنجاح!');
        router.visit(route('products.index'));
      },
      onError: (errors: any) => {
        const errorMessage = errors.error || Object.values(errors).join(', ') || 'فشل في إنشاء المنتج';
        toast.error(errorMessage);
      }
    });
  };

  const handleEditField = (field: string, value: string | string[]) => {
    if (!aiContent) return;

    setAiContent(prev => {
      if (!prev) return null;
      return { ...prev, [field]: value };
    });
    setEditingField(null);
  };

  const pageActions = [
    {
      label: t('Back'),
      icon: <ArrowLeft className="h-4 w-4" />,
      variant: 'outline' as const,
      onClick: () => router.visit(route('products.index'))
    },
  ];

  return (
    <PageTemplate
      title="إنشاء منتج باستخدام الذكاء الاصطناعي"
      description="استخدم الذكاء الاصطناعي لإنشاء منتج كامل وجاهز للبيع"
      url="/products/create-with-ai"
      actions={pageActions}
      breadcrumbs={[
        { title: 'Dashboard', href: route('dashboard') },
        { title: 'Products', href: route('products.index') },
        { title: 'Create with AI' }
      ]}
    >
      <div className="max-w-4xl mx-auto space-y-6">
        {/* Step Indicator */}
        <div className="flex items-center justify-center space-x-4 mb-6">
          <div className={`flex items-center ${currentStep === 'input' ? 'text-primary' : 'text-muted-foreground'}`}>
            <div className={`w-8 h-8 rounded-full flex items-center justify-center ${currentStep === 'input' ? 'bg-primary text-white' : 'bg-muted'}`}>
              1
            </div>
            <span className="ml-2 font-medium">إدخال البيانات</span>
          </div>
          <div className="w-12 h-0.5 bg-muted"></div>
          <div className={`flex items-center ${currentStep === 'preview' ? 'text-primary' : 'text-muted-foreground'}`}>
            <div className={`w-8 h-8 rounded-full flex items-center justify-center ${currentStep === 'preview' ? 'bg-primary text-white' : 'bg-muted'}`}>
              2
            </div>
            <span className="ml-2 font-medium">معاينة المحتوى</span>
          </div>
        </div>

        {currentStep === 'input' && (
          <Card>
            <CardHeader>
              <CardTitle className="flex items-center gap-2">
                <Sparkles className="h-5 w-5 text-primary" />
                الخطوة 1: إدخال البيانات الأساسية
              </CardTitle>
            </CardHeader>
            <CardContent className="space-y-6">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <Label htmlFor="name">اسم المنتج (اختياري)</Label>
                  <Input
                    id="name"
                    value={basicInfo.name}
                    onChange={(e) => handleBasicInfoChange('name', e.target.value)}
                    placeholder="مثال: هاتف ذكي"
                    className="mt-1"
                  />
                </div>

                <div>
                  <Label htmlFor="category_id">التصنيف</Label>
                  <Select
                    value={basicInfo.category_id}
                    onValueChange={(value) => handleBasicInfoChange('category_id', value)}
                  >
                    <SelectTrigger className="mt-1">
                      <SelectValue placeholder="اختر التصنيف" />
                    </SelectTrigger>
                    <SelectContent>
                      {categories && categories.map((cat: Category) => (
                        <SelectItem key={cat.id} value={cat.id.toString()}>
                          {cat.name}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>

                <div>
                  <Label htmlFor="price">السعر *</Label>
                  <Input
                    id="price"
                    type="number"
                    step="0.01"
                    value={basicInfo.price}
                    onChange={(e) => handleBasicInfoChange('price', e.target.value)}
                    placeholder="0.00"
                    className="mt-1"
                  />
                </div>

                <div>
                  <Label htmlFor="language">اللغة</Label>
                  <Select
                    value={basicInfo.language}
                    onValueChange={(value) => handleBasicInfoChange('language', value)}
                  >
                    <SelectTrigger className="mt-1">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value="ar">العربية</SelectItem>
                      <SelectItem value="en">English</SelectItem>
                    </SelectContent>
                  </Select>
                </div>
              </div>

              <div>
                <Label htmlFor="simple_description">وصف بسيط أو فكرة سريعة *</Label>
                <Textarea
                  id="simple_description"
                  value={basicInfo.simple_description}
                  onChange={(e) => handleBasicInfoChange('simple_description', e.target.value)}
                  placeholder="مثال: هاتف ذكي بشاشة كبيرة وكاميرا ممتازة وبطارية تدوم طويلاً..."
                  rows={4}
                  className="mt-1"
                />
                <p className="text-xs text-muted-foreground mt-1">
                  اكتب وصف بسيط أو فكرة عن المنتج. الذكاء الاصطناعي سيقوم بتوليد محتوى احترافي بناءً على هذا الوصف.
                </p>
              </div>

              <div>
                <Label>صورة المنتج (اختياري)</Label>
                <div className="mt-1">
                  <MediaPicker
                    value={basicInfo.cover_image}
                    onChange={(value) => handleBasicInfoChange('cover_image', value)}
                    placeholder="اختر صورة المنتج..."
                  />
                </div>
                <p className="text-xs text-muted-foreground mt-1">
                  يمكنك رفع صورة واحدة. سيتم استخدامها كصورة رئيسية للمنتج.
                </p>
              </div>

              <div className="flex items-center justify-end gap-4 pt-4 border-t">
                <Button
                  variant="outline"
                  onClick={() => router.visit(route('products.index'))}
                >
                  إلغاء
                </Button>
                <Button
                  onClick={handleGenerate}
                  disabled={isGenerating || (!basicInfo.simple_description && !basicInfo.name)}
                  className="min-w-[200px]"
                >
                  {isGenerating ? (
                    <>
                      <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                      جاري التوليد...
                    </>
                  ) : (
                    <>
                      <Sparkles className="h-4 w-4 mr-2" />
                      توليد المحتوى بالذكاء الاصطناعي
                    </>
                  )}
                </Button>
              </div>
            </CardContent>
          </Card>
        )}

        {currentStep === 'preview' && aiContent && (
          <div className="space-y-6">
            <Card>
              <CardHeader>
                <div className="flex items-center justify-between">
                  <CardTitle className="flex items-center gap-2">
                    <CheckCircle2 className="h-5 w-5 text-green-600" />
                    الخطوة 2: معاينة المحتوى المولد
                  </CardTitle>
                  <Badge variant="outline" className="bg-green-50 text-green-700">
                    تم التوليد بنجاح
                  </Badge>
                </div>
              </CardHeader>
              <CardContent className="space-y-6">
                {/* Title */}
                <div>
                  <div className="flex items-center justify-between mb-2">
                    <Label>العنوان الاحترافي</Label>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => setEditingField(editingField === 'title' ? null : 'title')}
                    >
                      <Edit2 className="h-4 w-4" />
                    </Button>
                  </div>
                  {editingField === 'title' ? (
                    <div className="space-y-2">
                      <Input
                        value={aiContent.title}
                        onChange={(e) => setAiContent(prev => prev ? { ...prev, title: e.target.value } : null)}
                        onBlur={() => setEditingField(null)}
                        autoFocus
                      />
                      <Button size="sm" onClick={() => setEditingField(null)}>حفظ</Button>
                    </div>
                  ) : (
                    <p className="text-lg font-semibold">{aiContent.title}</p>
                  )}
                </div>

                <Separator />

                {/* Description */}
                <div>
                  <div className="flex items-center justify-between mb-2">
                    <Label>الوصف الطويل</Label>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => setEditingField(editingField === 'description' ? null : 'description')}
                    >
                      <Edit2 className="h-4 w-4" />
                    </Button>
                  </div>
                  {editingField === 'description' ? (
                    <div className="space-y-2">
                      <Textarea
                        value={aiContent.description}
                        onChange={(e) => setAiContent(prev => prev ? { ...prev, description: e.target.value } : null)}
                        rows={8}
                        onBlur={() => setEditingField(null)}
                        autoFocus
                      />
                      <Button size="sm" onClick={() => setEditingField(null)}>حفظ</Button>
                    </div>
                  ) : (
                    <p className="text-muted-foreground whitespace-pre-wrap">{aiContent.description}</p>
                  )}
                </div>

                <Separator />

                {/* Details */}
                {aiContent.details && (
                  <div>
                    <div className="flex items-center justify-between mb-2">
                      <Label>التفاصيل</Label>
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setEditingField(editingField === 'details' ? null : 'details')}
                      >
                        <Edit2 className="h-4 w-4" />
                      </Button>
                    </div>
                    {editingField === 'details' ? (
                      <div className="space-y-2">
                        <Textarea
                          value={aiContent.details}
                          onChange={(e) => setAiContent(prev => prev ? { ...prev, details: e.target.value } : null)}
                          rows={8}
                          onBlur={() => setEditingField(null)}
                          autoFocus
                        />
                        <Button size="sm" onClick={() => setEditingField(null)}>حفظ</Button>
                      </div>
                    ) : (
                      <p className="text-muted-foreground whitespace-pre-wrap">{aiContent.details}</p>
                    )}
                  </div>
                )}

                <Separator />

                {/* Features */}
                <div>
                  <div className="flex items-center justify-between mb-2">
                    <Label>المميزات</Label>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => setEditingField(editingField === 'features' ? null : 'features')}
                    >
                      <Edit2 className="h-4 w-4" />
                    </Button>
                  </div>
                  {editingField === 'features' ? (
                    <div className="space-y-2">
                      <Textarea
                        value={aiContent.features.join('\n')}
                        onChange={(e) => {
                          const features = e.target.value.split('\n').filter(f => f.trim());
                          setAiContent(prev => prev ? { ...prev, features } : null);
                        }}
                        rows={6}
                        placeholder="كل مميزة في سطر"
                        onBlur={() => setEditingField(null)}
                        autoFocus
                      />
                      <Button size="sm" onClick={() => setEditingField(null)}>حفظ</Button>
                    </div>
                  ) : (
                    <ul className="list-disc list-inside space-y-2 text-muted-foreground">
                      {aiContent.features.map((feature, index) => (
                        <li key={index}>{feature}</li>
                      ))}
                    </ul>
                  )}
                </div>

                <Separator />

                {/* SEO Description */}
                <div>
                  <div className="flex items-center justify-between mb-2">
                    <Label>وصف SEO</Label>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => setEditingField(editingField === 'seo_description' ? null : 'seo_description')}
                    >
                      <Edit2 className="h-4 w-4" />
                    </Button>
                  </div>
                  {editingField === 'seo_description' ? (
                    <div className="space-y-2">
                      <Textarea
                        value={aiContent.seo_description}
                        onChange={(e) => setAiContent(prev => prev ? { ...prev, seo_description: e.target.value } : null)}
                        rows={3}
                        onBlur={() => setEditingField(null)}
                        autoFocus
                      />
                      <Button size="sm" onClick={() => setEditingField(null)}>حفظ</Button>
                    </div>
                  ) : (
                    <p className="text-muted-foreground">{aiContent.seo_description}</p>
                  )}
                </div>

                <Separator />

                {/* Specifications */}
                {aiContent.specifications && (
                  <div>
                    <div className="flex items-center justify-between mb-2">
                      <Label>المواصفات</Label>
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setEditingField(editingField === 'specifications' ? null : 'specifications')}
                      >
                        <Edit2 className="h-4 w-4" />
                      </Button>
                    </div>
                    {editingField === 'specifications' ? (
                      <div className="space-y-2">
                        <Textarea
                          value={aiContent.specifications}
                          onChange={(e) => setAiContent(prev => prev ? { ...prev, specifications: e.target.value } : null)}
                          rows={6}
                          onBlur={() => setEditingField(null)}
                          autoFocus
                        />
                        <Button size="sm" onClick={() => setEditingField(null)}>حفظ</Button>
                      </div>
                    ) : (
                      <p className="text-muted-foreground whitespace-pre-wrap">{aiContent.specifications}</p>
                    )}
                  </div>
                )}

                {/* Original Image Preview */}
                {basicInfo.cover_image && (
                  <div>
                    <div className="flex items-center justify-between mb-2">
                      <Label>الصورة الأصلية</Label>
                      {(!aiContent.generated_images || aiContent.generated_images.length === 0) && (
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={handleGenerateImages}
                          disabled={isGenerating}
                        >
                          {isGenerating ? (
                            <>
                              <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                              جاري التوليد...
                            </>
                          ) : (
                            <>
                              <Sparkles className="h-4 w-4 mr-2" />
                              توليد صور إضافية
                            </>
                          )}
                        </Button>
                      )}
                    </div>
                    <div className="mt-2">
                      <img
                        src={basicInfo.cover_image.startsWith('/storage') ? basicInfo.cover_image : `/storage/${basicInfo.cover_image}`}
                        alt="Product"
                        className="w-full max-w-md h-64 object-cover rounded-lg border"
                        onError={(e) => {
                          (e.target as HTMLImageElement).src = '/placeholder.jpg';
                        }}
                      />
                    </div>
                  </div>
                )}

                {/* Generated Images */}
                {aiContent.generated_images && aiContent.generated_images.length > 0 && (
                  <>
                    <Separator />
                    <div>
                      <Label>الصور المولدة بالذكاء الاصطناعي</Label>
                      <p className="text-xs text-muted-foreground mb-3">
                        تم إنشاء {aiContent.generated_images.length} صورة إضافية بناءً على الصورة الأصلية
                      </p>
                      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        {aiContent.generated_images.map((imagePath, index) => (
                          <div key={index} className="relative group">
                            <img
                              src={imagePath.startsWith('/storage') ? imagePath : `/storage/${imagePath}`}
                              alt={`Generated ${index + 1}`}
                              className="w-full h-48 object-cover rounded-lg border"
                              onError={(e) => {
                                (e.target as HTMLImageElement).src = '/placeholder.jpg';
                              }}
                            />
                            <div className="absolute top-2 right-2">
                              <Badge variant="secondary" className="bg-green-500 text-white">
                                AI Generated
                              </Badge>
                            </div>
                          </div>
                        ))}
                      </div>
                    </div>
                  </>
                )}

                <div className="flex items-center justify-between gap-4 pt-4 border-t">
                  <Button
                    variant="outline"
                    onClick={() => setCurrentStep('input')}
                  >
                    <ArrowLeft className="h-4 w-4 mr-2" />
                    العودة للخطوة السابقة
                  </Button>
                  <div className="flex gap-4">
                    <Button
                      variant="outline"
                      onClick={handleGenerate}
                      disabled={isGenerating}
                    >
                      <Sparkles className="h-4 w-4 mr-2" />
                      إعادة التوليد
                    </Button>
                    <Button
                      onClick={handleSaveProduct}
                      className="min-w-[150px]"
                    >
                      <Save className="h-4 w-4 mr-2" />
                      حفظ المنتج
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>
        )}
      </div>
    </PageTemplate>
  );
}
