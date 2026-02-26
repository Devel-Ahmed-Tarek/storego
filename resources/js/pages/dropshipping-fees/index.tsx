import React, { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog';
import { useTranslation } from 'react-i18next';
import { router, usePage } from '@inertiajs/react';
import { Plus, Edit, Trash2, Tag, Printer } from 'lucide-react';

export default function DropshippingFees() {
  const { t } = useTranslation();
  const { fees, currencies } = usePage().props as any;
  const [isDialogOpen, setIsDialogOpen] = useState(false);
  const [editingFee, setEditingFee] = useState<any>(null);
  const [formData, setFormData] = useState({
    name: '',
    description: '',
    is_active: true,
  });

  const handleOpenDialog = (fee?: any) => {
    if (fee) {
      setEditingFee(fee);
      setFormData({
        name: fee.name,
        description: fee.description || '',
        is_active: fee.is_active,
      });
    } else {
      setEditingFee(null);
      setFormData({
        name: '',
        description: '',
        is_active: true,
      });
    }
    setIsDialogOpen(true);
  };

  const handleCloseDialog = () => {
    setIsDialogOpen(false);
    setEditingFee(null);
    setFormData({
      name: '',
      description: '',
      is_active: true,
    });
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    if (editingFee) {
      router.put(route('dropshipping-fees.update', editingFee.id), formData, {
        preserveScroll: true,
        onSuccess: () => {
          handleCloseDialog();
        }
      });
    } else {
      router.post(route('dropshipping-fees.store'), formData, {
        preserveScroll: true,
        onSuccess: () => {
          handleCloseDialog();
        }
      });
    }
  };

  const handleDelete = (feeId: number) => {
    if (confirm(t('Are you sure you want to delete this fee?'))) {
      router.delete(route('dropshipping-fees.destroy', feeId), {
        preserveScroll: true,
      });
    }
  };

  const handlePrint = () => {
    window.print();
  };

  const pageActions = [
    {
      label: t('Print'),
      icon: <Printer className="h-4 w-4" />,
      variant: 'outline' as const,
      onClick: handlePrint
    },
    {
      label: t('Add Fee'),
      icon: <Plus className="h-4 w-4" />,
      variant: 'default' as const,
      onClick: () => handleOpenDialog()
    }
  ];

  return (
    <>
      <PageTemplate
        title={t('Dropshipping Fees')}
        description={t('Manage dropshipping fees that resellers can select when adding products')}
        url="/dropshipping-fees"
        actions={pageActions}
      >
        <div className="space-y-4">
          {fees && fees.length > 0 ? (
            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
              {fees.map((fee: any) => (
                <Card key={fee.id}>
                  <CardHeader>
                    <div className="flex items-center justify-between">
                      <CardTitle className="text-lg flex items-center gap-2">
                        <Tag className="h-5 w-5" />
                        {fee.name}
                      </CardTitle>
                      <Badge variant={fee.is_active ? 'default' : 'secondary'}>
                        {fee.is_active ? t('Active') : t('Inactive')}
                      </Badge>
                    </div>
                  </CardHeader>
                  <CardContent>
                    <div className="space-y-2">
                      {fee.description && (
                        <div>
                          <span className="text-sm text-muted-foreground">{t('Description')}:</span>
                          <p className="text-sm mt-1">{fee.description}</p>
                        </div>
                      )}
                      <div className="flex items-center justify-between pt-2 border-t">
                        <span className="text-xs text-muted-foreground">
                          {t('Created by')}: {fee.created_by || t('System')}
                        </span>
                        <div className="flex gap-2">
                          <Button
                            variant="outline"
                            size="sm"
                            onClick={() => handleOpenDialog(fee)}
                          >
                            <Edit className="h-4 w-4" />
                          </Button>
                          <Button
                            variant="outline"
                            size="sm"
                            onClick={() => handleDelete(fee.id)}
                          >
                            <Trash2 className="h-4 w-4" />
                          </Button>
                        </div>
                      </div>
                    </div>
                  </CardContent>
                </Card>
              ))}
            </div>
          ) : (
            <div className="text-center py-12">
              <Tag className="h-12 w-12 mx-auto text-muted-foreground mb-4" />
              <p className="text-muted-foreground">{t('No dropshipping fees found')}</p>
              <Button
                className="mt-4"
                onClick={() => handleOpenDialog()}
              >
                <Plus className="h-4 w-4 mr-2" />
                {t('Add First Fee')}
              </Button>
            </div>
          )}
        </div>
      </PageTemplate>

      <Dialog open={isDialogOpen} onOpenChange={setIsDialogOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>
              {editingFee ? t('Edit Dropshipping Fee') : t('Add Dropshipping Fee')}
            </DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmit}>
            <div className="space-y-4 py-4">
              <div>
                <Label htmlFor="name">{t('Fee Name')} *</Label>
                <Input
                  id="name"
                  value={formData.name}
                  onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                  required
                  placeholder={t('e.g., Standard Fee, Premium Fee')}
                />
              </div>
              <div>
                <Label htmlFor="description">{t('Description')}</Label>
                <textarea
                  id="description"
                  value={formData.description}
                  onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                  className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                  rows={3}
                  placeholder={t('Optional description for this fee')}
                />
              </div>
              <div className="flex items-center space-x-2">
                <input
                  type="checkbox"
                  id="is_active"
                  checked={formData.is_active}
                  onChange={(e) => setFormData({ ...formData, is_active: e.target.checked })}
                  className="rounded border-gray-300"
                />
                <Label htmlFor="is_active" className="cursor-pointer">
                  {t('Active')}
                </Label>
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={handleCloseDialog}>
                {t('Cancel')}
              </Button>
              <Button type="submit">
                {editingFee ? t('Update') : t('Create')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <style>{`
        @media print {
          /* Hide navigation, sidebar, and action buttons */
          nav, aside, .print\\:hidden,
          button, .page-actions,
          [class*="sidebar"], [class*="navigation"] {
            display: none !important;
          }

          /* Hide cards on print */
          .grid.gap-4 {
            display: none !important;
          }

          /* Show print table */
          .print\\:block {
            display: block !important;
          }

          /* Page setup */
          @page {
            margin: 1cm;
          }

          body {
            background: white;
          }

          /* Table styling for print */
          table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
          }

          th, td {
            border: 1px solid #000;
            padding: 8px;
            text-align: left;
          }

          th {
            background-color: #f0f0f0 !important;
            font-weight: bold;
          }

          /* Hide empty state on print */
          .text-center.py-12 {
            display: none !important;
          }
        }
      `}</style>
    </>
  );
}
