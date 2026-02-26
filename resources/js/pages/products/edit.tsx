import React, { useState, useEffect } from 'react';
import { PageTemplate } from '@/components/page-template';
import { ArrowLeft, Save, Plus, Trash2 } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Button } from '@/components/ui/button';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import MediaPicker from '@/components/MediaPicker';
import { RichTextEditor } from '@/components/ui/rich-text-editor';

export default function EditProduct() {
  const { t } = useTranslation();
  const { product, categories, taxes, supportsDropshipping, dropshippingCategories = [] } = usePage().props as any;

  const [formData, setFormData] = useState({
    name: product.name || '',
    sku: product.sku || '',
    description: product.description || '',
    specifications: product.specifications || '',
    details: product.details || '',
    price: product.price || '',
    sale_price: product.sale_price || '',
    stock: product.stock || 0,
    cover_image: product.cover_image || '',
    images: product.images || '',
    category_id: product.category_id ? String(product.category_id) : '',
    tax_id: product.tax_id ? String(product.tax_id) : '',
    is_active: product.is_active !== undefined ? product.is_active : true,
    is_downloadable: product.is_downloadable || false,
    downloadable_file: product.downloadable_file || '',
  });

  // Dropshipping state
  const [dropshippingData, setDropshippingData] = useState({
    is_dropshipping_enabled: product.is_dropshipping_enabled || false,
    dropshipping_wholesale_price: product.dropshipping_wholesale_price || '',
    dropshipping_commission_percentage: product.dropshipping_commission_percentage || '',
    dropshipping_available_quantity: product.dropshipping_available_quantity || '',
    dropshipping_category_id: product.dropshipping_category_id || '',
  });

  // Update form data when product data changes
  useEffect(() => {
    if (product) {
      setFormData({
        name: product.name || '',
        sku: product.sku || '',
        description: product.description || '',
        specifications: product.specifications || '',
        details: product.details || '',
        price: product.price || '',
        sale_price: product.sale_price || '',
        stock: product.stock || 0,
        cover_image: product.cover_image || '',
        images: product.images || '',
        category_id: product.category_id ? String(product.category_id) : '',
        tax_id: product.tax_id ? String(product.tax_id) : '',
        is_active: product.is_active !== undefined ? product.is_active : true,
        is_downloadable: product.is_downloadable || false,
        downloadable_file: product.downloadable_file || '',
      });

      setDropshippingData({
        is_dropshipping_enabled: product.is_dropshipping_enabled || false,
        dropshipping_wholesale_price: product.dropshipping_wholesale_price || '',
        dropshipping_commission_percentage: product.dropshipping_commission_percentage || '',
        dropshipping_available_quantity: product.dropshipping_available_quantity || '',
        dropshipping_category_id: product.dropshipping_category_id || '',
      });
    }
  }, [product]);

  const [customFields, setCustomFields] = useState(
    product.custom_fields && product.custom_fields.length > 0
      ? product.custom_fields
      : [{ name: '', value: '' }]
  );

  const [variants, setVariants] = useState(
    product.variants && product.variants.length > 0
      ? product.variants
      : [{ name: '', values: [''] }]
  );

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const { name, value, type } = e.target;
    setFormData({
      ...formData,
      [name]: type === 'number' ? parseFloat(value) : value
    });
  };

  const handleSwitchChange = (name: string, checked: boolean) => {
    setFormData({
      ...formData,
      [name]: checked
    });
  };

  const handleSelectChange = (name: string, value: string) => {
    setFormData({
      ...formData,
      [name]: value
    });
  };

  const handleSubmit = () => {
    // Convert variants and custom fields to the format expected by the backend
    const productData = {
      ...formData,
      variants: variants.filter(v => v.name.trim() !== ''),
      custom_fields: customFields.filter(f => f.name.trim() !== '')
    };

    router.put(route('products.update', product.id), productData);
  };

  const pageActions = [
    {
      label: t('Back'),
      icon: <ArrowLeft className="h-4 w-4" />,
      variant: 'outline' as const,
      onClick: () => router.visit(route('products.index'))
    },
    {
      label: t('Update Product'),
      icon: <Save className="h-4 w-4" />,
      variant: 'default' as const,
      onClick: handleSubmit
    }
  ];

  return (
    <PageTemplate
      title={t('Edit Product')}
      url="/products/edit"
      actions={pageActions}
      breadcrumbs={[
        { title: 'Dashboard', href: route('dashboard') },
        { title: 'Products', href: route('products.index') },
        { title: 'Edit Product' }
      ]}
    >
      <div className="space-y-6">
        <Tabs defaultValue="general" className="w-full">
          <TabsList className="grid w-full grid-cols-7">
            <TabsTrigger value="general">{t('General')}</TabsTrigger>
            <TabsTrigger value="pricing">{t('Pricing')}</TabsTrigger>
            <TabsTrigger value="inventory">{t('Inventory')}</TabsTrigger>
            <TabsTrigger value="content">{t('Content')}</TabsTrigger>
            <TabsTrigger value="variants">{t('Variants')}</TabsTrigger>
            <TabsTrigger value="dropshipping">{t('Dropshipping')}</TabsTrigger>
            <TabsTrigger value="advanced">{t('Advanced')}</TabsTrigger>
          </TabsList>

          <TabsContent value="general" className="space-y-4">
            <Card>
              <CardHeader>
                <CardTitle>{t('Product Information')}</CardTitle>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <Label htmlFor="name">{t('Product Name *')}</Label>
                    <Input
                      id="name"
                      name="name"
                      value={formData.name}
                      onChange={handleChange}
                      placeholder={t('Enter product name')}
                    />
                  </div>
                  <div>
                    <Label htmlFor="sku">{t('SKU *')}</Label>
                    <Input
                      id="sku"
                      name="sku"
                      value={formData.sku}
                      onChange={handleChange}
                      placeholder={t('Product SKU')}
                    />
                  </div>
                </div>
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <Label htmlFor="category_id">{t('Category *')}</Label>
                    <Select
                      value={formData.category_id}
                      onValueChange={(value) => handleSelectChange('category_id', value)}
                    >
                      <SelectTrigger>
                        <SelectValue placeholder={t('Select category')} />
                      </SelectTrigger>
                      <SelectContent>
                        {categories?.map((category: any) => (
                          <SelectItem key={category.id} value={String(category.id)}>
                            {category.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                  <div>
                    <Label htmlFor="tax_id">{t('Product Tax')}</Label>
                    <Select
                      value={formData.tax_id}
                      onValueChange={(value) => handleSelectChange('tax_id', value)}
                    >
                      <SelectTrigger>
                        <SelectValue placeholder={t('Select tax class')} />
                      </SelectTrigger>
                      <SelectContent>
                        {taxes?.map((tax: any) => (
                          <SelectItem key={tax.id} value={String(tax.id)}>
                            {tax.name} ({tax.rate}%)
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                </div>
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <MediaPicker
                      label={t('Cover Image *')}
                      value={formData.cover_image}
                      onChange={(value) => handleSelectChange('cover_image', value)}
                      placeholder={t('Select cover image...')}
                    />
                  </div>
                  <div>
                    <MediaPicker
                      label={t('Product Images')}
                      value={formData.images}
                      onChange={(value) => handleSelectChange('images', value)}
                      multiple={true}
                      placeholder={t('Select product images...')}
                    />
                  </div>
                </div>
                <div className="flex items-center justify-between">
                  <div>
                    <Label>{t('Product Display')}</Label>
                    <p className="text-sm text-muted-foreground">{t('Show product on store')}</p>
                  </div>
                  <Switch
                    checked={formData.is_active}
                    onCheckedChange={(checked) => handleSwitchChange('is_active', checked)}
                  />
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="pricing" className="space-y-4">
            <Card>
              <CardHeader>
                <CardTitle>{t('Pricing Information')}</CardTitle>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <Label htmlFor="price">{t('Price *')}</Label>
                    <Input
                      id="price"
                      name="price"
                      type="number"
                      step="0.01"
                      value={formData.price}
                      onChange={handleChange}
                      placeholder="0.00"
                    />
                  </div>
                  <div>
                    <Label htmlFor="sale_price">{t('Sale Price')}</Label>
                    <Input
                      id="sale_price"
                      name="sale_price"
                      type="number"
                      step="0.01"
                      value={formData.sale_price}
                      onChange={handleChange}
                      placeholder="0.00"
                    />
                  </div>
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="inventory" className="space-y-4">
            <Card>
              <CardHeader>
                <CardTitle>{t('Inventory Management')}</CardTitle>
              </CardHeader>
              <CardContent className="space-y-4">
                <div>
                  <Label htmlFor="stock">{t('Stock Quantity *')}</Label>
                  <Input
                    id="stock"
                    name="stock"
                    type="number"
                    value={formData.stock}
                    onChange={handleChange}
                    placeholder="0"
                  />
                </div>
                <div className="flex items-center justify-between">
                  <div>
                    <Label>{t('Downloadable Product')}</Label>
                    <p className="text-sm text-muted-foreground">{t('Is this a digital product?')}</p>
                  </div>
                  <Switch
                    checked={formData.is_downloadable}
                    onCheckedChange={(checked) => handleSwitchChange('is_downloadable', checked)}
                  />
                </div>
                <div>
                  <MediaPicker
                    label={t('Downloadable File')}
                    value={formData.downloadable_file}
                    onChange={(value) => handleSelectChange('downloadable_file', value)}
                    placeholder={t('Select downloadable file...')}
                  />
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="content" className="space-y-4">
            <Card>
              <CardHeader>
                <CardTitle>{t('Product Content')}</CardTitle>
              </CardHeader>
              <CardContent className="space-y-4">
                <div>
                  <Label>{t('Product Description')}</Label>
                  <RichTextEditor
                    key={`description-${product.id}`}
                    value={formData.description}
                    onChange={(value) => handleSelectChange('description', value)}
                    placeholder={t('Enter product description...')}
                  />
                </div>
                <div>
                  <Label>{t('Product Specifications')}</Label>
                  <RichTextEditor
                    key={`specifications-${product.id}`}
                    value={formData.specifications}
                    onChange={(value) => handleSelectChange('specifications', value)}
                    placeholder={t('Enter product specifications...')}
                  />
                </div>
                <div>
                  <Label>{t('Product Details')}</Label>
                  <RichTextEditor
                    key={`details-${product.id}`}
                    value={formData.details}
                    onChange={(value) => handleSelectChange('details', value)}
                    placeholder={t('Enter additional product details...')}
                  />
                </div>
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="variants" className="space-y-4">
            <Card>
              <CardHeader>
                <div className="flex items-center justify-between">
                  <CardTitle>{t('Product Variants')}</CardTitle>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setVariants([...variants, { name: '', values: [''] }])}
                  >
                    <Plus className="h-4 w-4 mr-2" />
                    {t('Add Variant')}
                  </Button>
                </div>
              </CardHeader>
              <CardContent className="space-y-4">
                {variants.map((variant, index) => (
                  <div key={index} className="border rounded-lg p-4 space-y-3">
                    <div className="flex items-center justify-between">
                      <Input
                        placeholder={t('Variant name (e.g., Color, Size)')}
                        value={variant.name}
                        onChange={(e) => {
                          const newVariants = [...variants];
                          newVariants[index].name = e.target.value;
                          setVariants(newVariants);
                        }}
                      />
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setVariants(variants.filter((_, i) => i !== index))}
                      >
                        <Trash2 className="h-4 w-4" />
                      </Button>
                    </div>
                    <div className="space-y-2">
                      {variant.values.map((value, valueIndex) => (
                        <div key={valueIndex} className="flex items-center space-x-2">
                          <Input
                            placeholder={t('Variant value')}
                            value={value}
                            onChange={(e) => {
                              const newVariants = [...variants];
                              newVariants[index].values[valueIndex] = e.target.value;
                              setVariants(newVariants);
                            }}
                          />
                          <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                              const newVariants = [...variants];
                              newVariants[index].values.push('');
                              setVariants(newVariants);
                            }}
                          >
                            <Plus className="h-4 w-4" />
                          </Button>
                        </div>
                      ))}
                    </div>
                  </div>
                ))}
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="dropshipping" className="space-y-4">
            <Card>
              <CardHeader>
                <CardTitle>{t('Dropshipping Settings')}</CardTitle>
              </CardHeader>
              <CardContent className="space-y-4">
                {!supportsDropshipping ? (
                  <div className="p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                    <p className="text-sm text-yellow-800">
                      {t('Your plan does not support dropshipping. Please upgrade to a plan with coins system.')}
                    </p>
                  </div>
                ) : (
                  <>
                    <div className="flex items-center justify-between">
                      <div>
                        <Label>{t('Enable Dropshipping')}</Label>
                        <p className="text-sm text-muted-foreground">{t('Allow other stores to sell this product')}</p>
                      </div>
                      <Switch
                        checked={dropshippingData.is_dropshipping_enabled}
                        onCheckedChange={(checked) => {
                          setDropshippingData({
                            ...dropshippingData,
                            is_dropshipping_enabled: checked
                          });
                        }}
                      />
                    </div>

                    {dropshippingData.is_dropshipping_enabled && (
                      <div className="space-y-4 pt-4 border-t">
                        <div className="grid grid-cols-2 gap-4">
                          <div>
                            <Label htmlFor="wholesale_price">{t('Wholesale Price *')}</Label>
                            <Input
                              id="wholesale_price"
                              type="number"
                              step="0.01"
                              value={dropshippingData.dropshipping_wholesale_price}
                              onChange={(e) => setDropshippingData({
                                ...dropshippingData,
                                dropshipping_wholesale_price: e.target.value
                              })}
                              placeholder="0.00"
                            />
                            <p className="text-xs text-muted-foreground mt-1">
                              {t('Price at which other stores can buy this product')}
                            </p>
                          </div>
                          <div>
                            <Label htmlFor="commission_percentage">{t('Commission Percentage *')}</Label>
                            <Input
                              id="commission_percentage"
                              type="number"
                              step="0.01"
                              min="0"
                              max="100"
                              value={dropshippingData.dropshipping_commission_percentage}
                              onChange={(e) => setDropshippingData({
                                ...dropshippingData,
                                dropshipping_commission_percentage: e.target.value
                              })}
                              placeholder="10"
                            />
                            <p className="text-xs text-muted-foreground mt-1">
                              {t('Commission percentage for resellers')}
                            </p>
                          </div>
                        </div>
                        <div>
                          <Label htmlFor="available_quantity">{t('Available Quantity for Dropshipping')}</Label>
                          <Input
                            id="available_quantity"
                            type="number"
                            min="0"
                            value={dropshippingData.dropshipping_available_quantity}
                            onChange={(e) => setDropshippingData({
                              ...dropshippingData,
                              dropshipping_available_quantity: e.target.value
                            })}
                            placeholder="0"
                          />
                          <p className="text-xs text-muted-foreground mt-1">
                            {t('Leave empty for unlimited quantity')}
                          </p>
                        </div>
                        <div>
                          <Label htmlFor="dropshipping_category_id">{t('Dropshipping Category')}</Label>
                          <select
                            id="dropshipping_category_id"
                            value={dropshippingData.dropshipping_category_id}
                            onChange={(e) => setDropshippingData({
                              ...dropshippingData,
                              dropshipping_category_id: e.target.value
                            })}
                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                          >
                            <option value="">{t('No Category')}</option>
                            {dropshippingCategories.map((category: any) => (
                              <option key={category.id} value={category.id}>
                                {category.name} {category.description ? `- ${category.description}` : ''}
                              </option>
                            ))}
                          </select>
                          <p className="text-xs text-muted-foreground mt-1">
                            {t('Select a dropshipping category (optional)')}
                          </p>
                        </div>
                        <Button
                          type="button"
                          onClick={() => {
                            if (dropshippingData.is_dropshipping_enabled) {
                              // Validate required fields
                              const wholesalePriceStr = dropshippingData.dropshipping_wholesale_price?.toString().trim() || '';
                              const commissionPercentageStr = dropshippingData.dropshipping_commission_percentage?.toString().trim() || '';

                              if (!wholesalePriceStr || !commissionPercentageStr) {
                                alert(t('Please fill in all required fields') + ': ' + t('Wholesale Price *') + ' ' + t('and') + ' ' + t('Commission Percentage *'));
                                return;
                              }

                              const wholesalePriceNum = parseFloat(wholesalePriceStr);
                              const commissionPercentageNum = parseFloat(commissionPercentageStr);

                              if (isNaN(wholesalePriceNum) || wholesalePriceNum < 0) {
                                alert(t('Wholesale Price *') + ' ' + t('must be a valid number'));
                                return;
                              }

                              if (isNaN(commissionPercentageNum) || commissionPercentageNum < 0 || commissionPercentageNum > 100) {
                                alert(t('Commission Percentage *') + ' ' + t('must be between 0 and 100'));
                                return;
                              }

                              // Convert to numbers and handle empty values
                              const wholesalePrice = wholesalePriceNum;
                              const commissionPercentage = commissionPercentageNum;
                              const availableQuantity = dropshippingData.dropshipping_available_quantity
                                ? parseInt(dropshippingData.dropshipping_available_quantity.toString())
                                : null;

                              router.post(route('products.dropshipping.enable', product.id), {
                                wholesale_price: wholesalePrice,
                                commission_percentage: commissionPercentage,
                                available_quantity: availableQuantity,
                                dropshipping_category_id: dropshippingData.dropshipping_category_id || null,
                              }, {
                                preserveScroll: true,
                                onSuccess: () => {
                                  // Reload the page to get fresh product data
                                  router.reload({ only: ['product'], preserveScroll: true });
                                },
                                onError: (errors) => {
                                  console.error('Dropshipping update error:', errors);
                                  if (errors.wholesale_price) {
                                    alert(errors.wholesale_price);
                                  } else if (errors.commission_percentage) {
                                    alert(errors.commission_percentage);
                                  } else if (errors.available_quantity) {
                                    alert(errors.available_quantity);
                                  } else {
                                    alert(t('Failed to update dropshipping settings'));
                                  }
                                }
                              });
                            } else {
                              router.post(route('products.dropshipping.disable', product.id), {
                                preserveScroll: true,
                                onSuccess: () => {
                                  router.reload();
                                }
                              });
                            }
                          }}
                        >
                          {dropshippingData.is_dropshipping_enabled ? t('Update Dropshipping Settings') : t('Enable Dropshipping')}
                        </Button>
                      </div>
                    )}
                  </>
                )}
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="advanced" className="space-y-4">
            <Card>
              <CardHeader>
                <div className="flex items-center justify-between">
                  <CardTitle>{t('Custom Fields')}</CardTitle>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setCustomFields([...customFields, { name: '', value: '' }])}
                  >
                    <Plus className="h-4 w-4 mr-2" />
                    {t('Add Field')}
                  </Button>
                </div>
              </CardHeader>
              <CardContent className="space-y-4">
                {customFields.map((field, index) => (
                  <div key={index} className="flex items-center space-x-2">
                    <Input
                      placeholder={t('Field name')}
                      value={field.name}
                      onChange={(e) => {
                        const newFields = [...customFields];
                        newFields[index].name = e.target.value;
                        setCustomFields(newFields);
                      }}
                    />
                    <Input
                      placeholder={t('Field value')}
                      value={field.value}
                      onChange={(e) => {
                        const newFields = [...customFields];
                        newFields[index].value = e.target.value;
                        setCustomFields(newFields);
                      }}
                    />
                    <Button
                      type="button"
                      variant="ghost"
                      size="sm"
                      onClick={() => setCustomFields(customFields.filter((_, i) => i !== index))}
                    >
                      <Trash2 className="h-4 w-4" />
                    </Button>
                  </div>
                ))}
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </div>
    </PageTemplate>
  );
}
