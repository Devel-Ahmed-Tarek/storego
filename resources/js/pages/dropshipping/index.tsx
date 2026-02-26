import React, { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import { Search, Package, Plus, DollarSign, Percent, ShoppingCart, Tag, Filter, X } from 'lucide-react';
import { getImageUrl } from '@/utils/image-helper';
import { formatCurrency } from '@/utils/helpers';

export default function DropshippingProducts() {
  const { t } = useTranslation();
  const { products, dropshippingCategories = [], storeCategories = [] } = usePage().props as any;
  const [searchTerm, setSearchTerm] = useState('');
  const [selectedCategoryId, setSelectedCategoryId] = useState<number | null>(null);
  const [minPrice, setMinPrice] = useState<string>('');
  const [maxPrice, setMaxPrice] = useState<string>('');
  const [minCommission, setMinCommission] = useState<string>('');
  const [maxCommission, setMaxCommission] = useState<string>('');
  const [showFilters, setShowFilters] = useState(false);
  const [sellingPrices, setSellingPrices] = useState<Record<number, string>>({});
  const [selectedStoreCategories, setSelectedStoreCategories] = useState<Record<number, number | null>>({});

  const filteredProducts = products.filter((product: any) => {
    // Search filter
    const matchesSearch = product.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      product.description?.toLowerCase().includes(searchTerm.toLowerCase());

    // Category filter
    const matchesCategory = !selectedCategoryId ||
      (product.dropshipping_category && product.dropshipping_category.id === selectedCategoryId);

    // Price filter
    const productPrice = parseFloat(product.wholesale_price) || 0;
    const matchesMinPrice = !minPrice || productPrice >= parseFloat(minPrice);
    const matchesMaxPrice = !maxPrice || productPrice <= parseFloat(maxPrice);

    // Commission filter
    const productCommission = parseFloat(product.commission_percentage) || 0;
    const matchesMinCommission = !minCommission || productCommission >= parseFloat(minCommission);
    const matchesMaxCommission = !maxCommission || productCommission <= parseFloat(maxCommission);

    return matchesSearch && matchesCategory && matchesMinPrice && matchesMaxPrice &&
      matchesMinCommission && matchesMaxCommission;
  });

  const hasActiveFilters = selectedCategoryId || minPrice || maxPrice || minCommission || maxCommission;

  const clearFilters = () => {
    setSelectedCategoryId(null);
    setMinPrice('');
    setMaxPrice('');
    setMinCommission('');
    setMaxCommission('');
  };

  const handleAddToStore = (productId: number) => {
    const sellingPrice = sellingPrices[productId];
    if (!sellingPrice || parseFloat(sellingPrice) <= 0) {
      alert(t('Please enter a valid selling price'));
      return;
    }

    const storeCategoryId = selectedStoreCategories[productId] || null;

    router.post(route('dropshipping.add-to-store'), {
      product_id: productId,
      selling_price: sellingPrice,
      category_id: storeCategoryId,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        router.reload();
      }
    });
  };

  return (
    <PageTemplate
      title={t('Dropshipping Products')}
      description={t('Browse and add dropshipping products to your store')}
      url="/dropshipping"
    >
      <div className="space-y-6">
        {/* Search and Filter Toggle */}
        <div className="flex items-center gap-4">
          <div className="flex-1 relative">
            <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <Input
              placeholder={t('Search products...')}
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className="pl-10"
            />
          </div>
          <Button
            variant="outline"
            onClick={() => setShowFilters(!showFilters)}
            className="flex items-center gap-2"
          >
            <Filter className="h-4 w-4" />
            {t('Filters')}
            {hasActiveFilters && (
              <Badge variant="secondary" className="ml-1">
                {[selectedCategoryId, minPrice, maxPrice, minCommission, maxCommission].filter(Boolean).length}
              </Badge>
            )}
          </Button>
          {hasActiveFilters && (
            <Button
              variant="ghost"
              size="sm"
              onClick={clearFilters}
              className="flex items-center gap-1"
            >
              <X className="h-4 w-4" />
              {t('Clear Filters')}
            </Button>
          )}
        </div>

        {/* Advanced Filters Panel */}
        {showFilters && (
          <Card>
            <CardContent className="p-4">
              <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                {/* Category Filter */}
                {dropshippingCategories.length > 0 && (
                  <div>
                    <Label className="text-sm font-medium mb-2 block">
                      {t('Dropshipping Category')}
                    </Label>
                    <select
                      value={selectedCategoryId || ''}
                      onChange={(e) => setSelectedCategoryId(e.target.value ? parseInt(e.target.value) : null)}
                      className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    >
                      <option value="">{t('All Categories')}</option>
                      {dropshippingCategories.map((category: any) => (
                        <option key={category.id} value={category.id}>
                          {category.name}
                        </option>
                      ))}
                    </select>
                  </div>
                )}

                {/* Min Price Filter */}
                <div>
                  <Label htmlFor="min-price" className="text-sm font-medium mb-2 block">
                    {t('Min Wholesale Price')}
                  </Label>
                  <Input
                    id="min-price"
                    type="number"
                    step="0.01"
                    min="0"
                    placeholder="0.00"
                    value={minPrice}
                    onChange={(e) => setMinPrice(e.target.value)}
                  />
                </div>

                {/* Max Price Filter */}
                <div>
                  <Label htmlFor="max-price" className="text-sm font-medium mb-2 block">
                    {t('Max Wholesale Price')}
                  </Label>
                  <Input
                    id="max-price"
                    type="number"
                    step="0.01"
                    min="0"
                    placeholder="0.00"
                    value={maxPrice}
                    onChange={(e) => setMaxPrice(e.target.value)}
                  />
                </div>

                {/* Min Commission Filter */}
                <div>
                  <Label htmlFor="min-commission" className="text-sm font-medium mb-2 block">
                    {t('Min Commission')} (%)
                  </Label>
                  <Input
                    id="min-commission"
                    type="number"
                    step="0.01"
                    min="0"
                    max="100"
                    placeholder="0.00"
                    value={minCommission}
                    onChange={(e) => setMinCommission(e.target.value)}
                  />
                </div>

                {/* Max Commission Filter */}
                <div>
                  <Label htmlFor="max-commission" className="text-sm font-medium mb-2 block">
                    {t('Max Commission')} (%)
                  </Label>
                  <Input
                    id="max-commission"
                    type="number"
                    step="0.01"
                    min="0"
                    max="100"
                    placeholder="100.00"
                    value={maxCommission}
                    onChange={(e) => setMaxCommission(e.target.value)}
                  />
                </div>
              </div>
            </CardContent>
          </Card>
        )}

        {/* Products Grid */}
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
                  {/* Wholesale Price Section */}
                  <div className="bg-gray-50 p-3 rounded-md space-y-2">
                    <div className="flex items-center justify-between">
                      <span className="text-sm font-medium text-gray-700 flex items-center gap-1">
                        <DollarSign className="h-4 w-4" />
                        {t('Wholesale Price')}:
                      </span>
                      <span className="font-bold text-lg text-primary">
                        {formatCurrency(product.wholesale_price)}
                      </span>
                    </div>
                    {product.supplier_currency && product.supplier_currency !== product.wholesale_price_currency && (
                      <div className="text-xs text-gray-600 border-t border-gray-200 pt-2 mt-2 space-y-1">
                        <div className="flex items-center justify-between">
                          <span className="text-gray-500">{t('Original price in supplier currency')}:</span>
                          <span className="font-semibold text-gray-700">
                            {product.wholesale_price_original} {product.supplier_currency}
                          </span>
                        </div>
                        <div className="flex items-center justify-between">
                          <span className="text-gray-500">{t('Converted to your currency')}:</span>
                          <span className="font-semibold text-primary">
                            {formatCurrency(product.wholesale_price)} ({product.wholesale_price_currency})
                          </span>
                        </div>
                      </div>
                    )}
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
                  {product.store && (
                    <div className="text-xs text-muted-foreground">
                      {t('Supplier')}: {product.store.name}
                    </div>
                  )}
                  {product.dropshipping_category && (
                    <div className="flex items-center gap-1 text-xs">
                      <Tag className="h-3 w-3 text-primary" />
                      <span className="text-muted-foreground">{t('Dropshipping Category')}:</span>
                      <Badge variant="outline" className="text-xs">
                        {product.dropshipping_category.name}
                      </Badge>
                    </div>
                  )}
                </div>

                {product.is_available && (
                  <div className="space-y-2 pt-2 border-t">
                    <div>
                      <Label htmlFor={`price-${product.id}`} className="text-sm">
                        {t('Your Selling Price')} *
                      </Label>
                      <Input
                        id={`price-${product.id}`}
                        type="number"
                        step="0.01"
                        min="0"
                        placeholder="0.00"
                        value={sellingPrices[product.id] || ''}
                        onChange={(e) => setSellingPrices({
                          ...sellingPrices,
                          [product.id]: e.target.value
                        })}
                        className="mt-1"
                      />
                    </div>

                    {/* Store Category Selection - This is for the reseller's store categories */}
                    <div>
                      <Label htmlFor={`store-category-${product.id}`} className="text-sm flex items-center gap-1">
                        <Tag className="h-3 w-3" />
                        {t('Select Category for Your Store')} ({t('Optional')})
                      </Label>
                      <select
                        id={`store-category-${product.id}`}
                        value={selectedStoreCategories[product.id] || ''}
                        onChange={(e) => setSelectedStoreCategories({
                          ...selectedStoreCategories,
                          [product.id]: e.target.value ? parseInt(e.target.value) : null
                        })}
                        className="mt-1 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                      >
                        <option value="">{t('No Category')}</option>
                        {storeCategories && storeCategories.length > 0 ? (
                          storeCategories.map((category: any) => (
                            <option key={category.id} value={category.id}>
                              {category.name}
                            </option>
                          ))
                        ) : (
                          <option value="" disabled>{t('No categories available in your store')}</option>
                        )}
                      </select>
                      <p className="text-xs text-muted-foreground mt-1">
                        {t('Select the category where this product will appear in your store')}
                      </p>
                    </div>
                    <Button
                      className="w-full"
                      onClick={() => handleAddToStore(product.id)}
                      disabled={!sellingPrices[product.id] || parseFloat(sellingPrices[product.id]) <= 0}
                    >
                      <Plus className="h-4 w-4 mr-2" />
                      {t('Add to My Store')}
                    </Button>
                  </div>
                )}
              </CardContent>
            </Card>
          ))}
        </div>

        {filteredProducts.length === 0 && (
          <div className="text-center py-12">
            <Package className="h-12 w-12 mx-auto text-muted-foreground mb-4" />
            <p className="text-muted-foreground">{t('No dropshipping products available')}</p>
          </div>
        )}
      </div>
    </PageTemplate>
  );
}
