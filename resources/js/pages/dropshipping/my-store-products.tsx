import React, { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import { Package, DollarSign, Percent, ShoppingCart, Filter, Tag, Edit2, Check, X, Star, TrendingUp, Trash2, Power } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { getImageUrl } from '@/utils/image-helper';
import { formatCurrency } from '@/utils/helpers';

export default function MyStoreDropshippingProducts() {
  const { t } = useTranslation();
  const { products, storeCategories = [] } = usePage().props as any;
  const [selectedCategoryId, setSelectedCategoryId] = useState<number | null>(null);
  const [editingProductId, setEditingProductId] = useState<number | null>(null);
  const [editingField, setEditingField] = useState<'category' | 'price' | null>(null);
  const [editingCategoryId, setEditingCategoryId] = useState<number | null>(null);
  const [editingPrice, setEditingPrice] = useState<string>('');

  const filteredProducts = products.filter((product: any) => {
    if (!selectedCategoryId) return true;
    
    // Filter by store category (category selected by reseller)
    if (product.store_category) {
      return product.store_category.id === selectedCategoryId;
    }
    
    // If no category assigned, show in "No Category" filter
    return selectedCategoryId === 0;
  });

  const handleEditCategory = (productId: number, currentCategoryId: number | null) => {
    setEditingProductId(productId);
    setEditingField('category');
    setEditingCategoryId(currentCategoryId);
  };

  const handleEditPrice = (productId: number, currentPrice: number) => {
    setEditingProductId(productId);
    setEditingField('price');
    setEditingPrice(currentPrice.toString());
  };

  const handleSave = (productId: number) => {
    const data: any = {};
    
    if (editingField === 'category') {
      data.category_id = editingCategoryId;
    } else if (editingField === 'price') {
      if (!editingPrice || parseFloat(editingPrice) <= 0) {
        alert(t('Please enter a valid price'));
        return;
      }
      data.selling_price = parseFloat(editingPrice);
    }

    router.put(route('dropshipping.my-store-products.update', productId), data, {
      preserveScroll: true,
      onSuccess: () => {
        setEditingProductId(null);
        setEditingField(null);
        setEditingCategoryId(null);
        setEditingPrice('');
      }
    });
  };

  const handleCancelEdit = () => {
    setEditingProductId(null);
    setEditingField(null);
    setEditingCategoryId(null);
    setEditingPrice('');
  };

  const handleToggleField = (productId: number, field: 'is_active' | 'is_featured' | 'is_trending', currentValue: boolean) => {
    router.put(route('dropshipping.my-store-products.update', productId), {
      [field]: !currentValue,
    }, {
      preserveScroll: true,
    });
  };

  const handleDelete = (productId: number) => {
    if (confirm(t('Are you sure you want to delete this product? It will be hidden from your store but can be restored later.'))) {
      router.delete(route('dropshipping.my-store-products.delete', productId), {
        preserveScroll: true,
      });
    }
  };

  return (
    <PageTemplate
      title={t('My Dropshipping Products')}
      description={t('Products from dropshipping in your store')}
      url="/dropshipping/my-store-products"
    >
      <div className="space-y-6">
        {/* Filter */}
        <div className="flex items-center gap-4">
          <div className="flex items-center gap-2">
            <Filter className="h-4 w-4 text-muted-foreground" />
            <Label className="text-sm font-medium">{t('Filter by Category')}:</Label>
          </div>
          <select
            value={selectedCategoryId || ''}
            onChange={(e) => setSelectedCategoryId(e.target.value ? parseInt(e.target.value) : null)}
            className="rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            <option value="">{t('All Categories')}</option>
            <option value="0">{t('No Category')}</option>
            {storeCategories.map((category: any) => (
              <option key={category.id} value={category.id}>
                {category.name}
              </option>
            ))}
          </select>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          {filteredProducts.map((product: any) => (
            <Card key={product.id} className="overflow-hidden">
              <div className="relative">
                <img
                  src={getImageUrl(product.cover_image)}
                  alt={product.name}
                  className="w-full h-48 object-cover"
                />
                <div className="absolute top-2 right-2">
                  {product.is_available ? (
                    <Badge className="bg-green-500">{t('Available')}</Badge>
                  ) : (
                    <Badge variant="outline">{t('Out of Stock')}</Badge>
                  )}
                </div>
              </div>
              <CardContent className="p-4 space-y-4">
                <div>
                  <h3 className="font-semibold text-lg mb-1">{product.name}</h3>
                  {product.description && (
                    <p className="text-sm text-muted-foreground line-clamp-2">
                      {product.description}
                    </p>
                  )}
                </div>

                <div className="space-y-2">
                  {/* Store Category Section */}
                  <div className="bg-gray-50 p-3 rounded-md">
                    {editingProductId === product.id && editingField === 'category' ? (
                      <div className="space-y-2">
                        <Label className="text-sm font-medium flex items-center gap-1">
                          <Tag className="h-3 w-3" />
                          {t('Category in Your Store')}:
                        </Label>
                        <select
                          value={editingCategoryId || ''}
                          onChange={(e) => setEditingCategoryId(e.target.value ? parseInt(e.target.value) : null)}
                          className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                        >
                          <option value="">{t('No Category')}</option>
                          {storeCategories.map((category: any) => (
                            <option key={category.id} value={category.id}>
                              {category.name}
                            </option>
                          ))}
                        </select>
                        <div className="flex items-center gap-2 mt-2">
                          <Button
                            size="sm"
                            onClick={() => handleSave(product.id)}
                            className="flex items-center gap-1"
                          >
                            <Check className="h-3 w-3" />
                            {t('Save')}
                          </Button>
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={handleCancelEdit}
                            className="flex items-center gap-1"
                          >
                            <X className="h-3 w-3" />
                            {t('Cancel')}
                          </Button>
                        </div>
                      </div>
                    ) : (
                      <div className="flex items-center justify-between">
                        <div className="flex items-center gap-1">
                          <Tag className="h-3 w-3 text-primary" />
                          <span className="text-sm font-medium">{t('Category in Your Store')}:</span>
                        </div>
                        <div className="flex items-center gap-2">
                          {product.store_category ? (
                            <Badge variant="outline">{product.store_category.name}</Badge>
                          ) : (
                            <span className="text-xs text-muted-foreground">{t('No Category')}</span>
                          )}
                          {editingProductId !== product.id && (
                            <Button
                              size="sm"
                              variant="ghost"
                              onClick={() => handleEditCategory(product.id, product.store_category?.id || null)}
                              className="h-6 w-6 p-0"
                            >
                              <Edit2 className="h-3 w-3" />
                            </Button>
                          )}
                        </div>
                      </div>
                    )}
                  </div>

                  {/* Your Price Section */}
                  <div className="bg-gray-50 p-3 rounded-md">
                    {editingProductId === product.id && editingField === 'price' ? (
                      <div className="space-y-2">
                        <Label className="text-sm font-medium flex items-center gap-1">
                          <DollarSign className="h-3 w-3" />
                          {t('Your Price')}:
                        </Label>
                        <input
                          type="number"
                          step="0.01"
                          min="0"
                          value={editingPrice}
                          onChange={(e) => setEditingPrice(e.target.value)}
                          className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                          placeholder="0.00"
                        />
                        <div className="flex items-center gap-2 mt-2">
                          <Button
                            size="sm"
                            onClick={() => handleSave(product.id)}
                            className="flex items-center gap-1"
                          >
                            <Check className="h-3 w-3" />
                            {t('Save')}
                          </Button>
                          <Button
                            size="sm"
                            variant="outline"
                            onClick={handleCancelEdit}
                            className="flex items-center gap-1"
                          >
                            <X className="h-3 w-3" />
                            {t('Cancel')}
                          </Button>
                        </div>
                      </div>
                    ) : (
                      <div className="flex items-center justify-between">
                        <span className="text-sm font-medium flex items-center gap-1">
                          <DollarSign className="h-4 w-4" />
                          {t('Your Price')}:
                        </span>
                        <div className="flex items-center gap-2">
                          <span className="font-semibold">
                            {formatCurrency(product.selling_price)}
                          </span>
                          {editingProductId !== product.id && (
                            <Button
                              size="sm"
                              variant="ghost"
                              onClick={() => handleEditPrice(product.id, product.selling_price)}
                              className="h-6 w-6 p-0"
                            >
                              <Edit2 className="h-3 w-3" />
                            </Button>
                          )}
                        </div>
                      </div>
                    )}
                  </div>
                  <div className="flex items-center justify-between text-sm">
                    <span className="text-muted-foreground flex items-center gap-1">
                      <DollarSign className="h-4 w-4" />
                      {t('Wholesale Price')}:
                    </span>
                    <span className="font-semibold">
                      {formatCurrency(product.wholesale_price)}
                    </span>
                  </div>
                  <div className="flex items-center justify-between text-sm">
                    <span className="text-muted-foreground flex items-center gap-1">
                      <Percent className="h-4 w-4" />
                      {t('Commission')}:
                    </span>
                    <span className="font-semibold">
                      {product.commission_percentage}%
                    </span>
                  </div>
                  <div className="flex items-center justify-between text-sm">
                    <span className="text-muted-foreground flex items-center gap-1">
                      <Package className="h-4 w-4" />
                      {t('Available Quantity')}:
                    </span>
                    <span className="font-semibold">
                      {product.available_quantity ?? t('Unlimited')}
                    </span>
                  </div>
                  {product.supplier && (
                    <div className="text-xs text-muted-foreground">
                      {t('Supplier')}: {product.supplier.name}
                    </div>
                  )}
                </div>

                {/* Product Controls */}
                <div className="pt-4 border-t space-y-3">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                      <Power className="h-4 w-4 text-muted-foreground" />
                      <Label className="text-sm font-medium">{t('Active')}</Label>
                    </div>
                    <Switch
                      checked={product.is_active}
                      onCheckedChange={() => handleToggleField(product.id, 'is_active', product.is_active)}
                    />
                  </div>
                  
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                      <Star className="h-4 w-4 text-yellow-500" />
                      <Label className="text-sm font-medium">{t('Featured Product')}</Label>
                    </div>
                    <Switch
                      checked={product.is_featured || false}
                      onCheckedChange={() => handleToggleField(product.id, 'is_featured', product.is_featured || false)}
                    />
                  </div>
                  
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                      <TrendingUp className="h-4 w-4 text-green-500" />
                      <Label className="text-sm font-medium">{t('Trending Now')}</Label>
                    </div>
                    <Switch
                      checked={product.is_trending || false}
                      onCheckedChange={() => handleToggleField(product.id, 'is_trending', product.is_trending || false)}
                    />
                  </div>
                  
                  <div className="pt-2 border-t">
                    <Button
                      variant="destructive"
                      size="sm"
                      className="w-full flex items-center justify-center gap-2"
                      onClick={() => handleDelete(product.id)}
                    >
                      <Trash2 className="h-4 w-4" />
                      {t('Delete Product')}
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>
          ))}
        </div>

        {filteredProducts.length === 0 && (
          <div className="text-center py-12">
            <Package className="h-12 w-12 mx-auto text-muted-foreground mb-4" />
            <p className="text-muted-foreground">{t('No dropshipping products in your store')}</p>
          </div>
        )}
      </div>
    </PageTemplate>
  );
}
