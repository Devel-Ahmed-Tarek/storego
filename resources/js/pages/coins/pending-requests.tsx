import { PageTemplate } from '@/components/page-template';
import { useEffect, useState } from 'react';
import { usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Search, Check, X, AlertCircle, DollarSign, Coins, Store, User } from 'lucide-react';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

interface CoinPurchase {
  id: number;
  store_id: number;
  user_id: number;
  coins_amount: number;
  amount: number;
  currency: string;
  payment_method: string;
  receipt_number?: string;
  receipt_notes?: string;
  notes?: string;
  status: string;
  created_at: string;
  store?: {
    id: number;
    name: string;
  };
  user?: {
    id: number;
    name: string;
    email: string;
  };
}

export default function PendingCoinRequestsPage() {
  const { t } = useTranslation();
  const { flash, pendingRequests, filters: pageFilters = {}, auth } = usePage().props as any;
  
  const [searchTerm, setSearchTerm] = useState(pageFilters.search || '');
  const [rejectDialogOpen, setRejectDialogOpen] = useState<number | null>(null);
  const [rejectionReason, setRejectionReason] = useState('');

  const handleSearch = (e: React.FormEvent) => {
    e.preventDefault();
    router.get(route('coins.pending-requests'), {
      search: searchTerm || undefined,
      per_page: pageFilters.per_page || 15,
    }, { preserveState: true, preserveScroll: true });
  };

  const handleApprove = (purchaseId: number) => {
    if (confirm(t('Are you sure you want to approve this request? Coins will be added to the store.'))) {
      router.post(route('coins.pending-requests.approve', purchaseId), {}, {
        preserveScroll: true,
        onSuccess: () => {
          // Success handled by flash message
        },
      });
    }
  };

  const handleReject = (purchaseId: number) => {
    router.post(route('coins.pending-requests.reject', purchaseId), {
      rejection_reason: rejectionReason,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        setRejectDialogOpen(null);
        setRejectionReason('');
      },
    });
  };

  const formatCurrency = (amount: number, currency: string = 'USD') => {
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: currency,
    }).format(amount);
  };

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('ar-EG', {
      year: 'numeric',
      month: 'long',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  };

  const pageTitle = t('Pending Coin Purchase Requests');
  const breadcrumbs = [
    { title: t('Dashboard'), href: route('dashboard') },
    { title: t('Coins Management'), href: route('coins.admin-stats') },
    { title: pageTitle }
  ];

  return (
    <PageTemplate 
      title={pageTitle} 
      url="/admin/coins/pending-requests"
      breadcrumbs={breadcrumbs}
      noPadding
    >
      <div className="space-y-4">
        {/* Search Bar */}
        <Card>
          <CardContent className="pt-6">
            <form onSubmit={handleSearch} className="flex gap-2">
              <div className="relative flex-1">
                <Search className="absolute left-2.5 top-2.5 h-4 w-4 text-muted-foreground" />
                <Input
                  placeholder={t('Search by user name, email, store name, or receipt number...')}
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  className="pl-9"
                />
              </div>
              <Button type="submit" size="sm">
                <Search className="h-4 w-4 mr-1.5" />
                {t('Search')}
              </Button>
            </form>
          </CardContent>
        </Card>

        {/* Statistics Card */}
        {pendingRequests?.data && pendingRequests.data.length > 0 && (
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  {t('Total Pending Requests')}
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-2xl font-bold">{pendingRequests.total}</div>
              </CardContent>
            </Card>
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  {t('Total Amount Pending')}
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-2xl font-bold">
                  {formatCurrency(
                    pendingRequests.data.reduce((sum: number, req: CoinPurchase) => sum + parseFloat(req.amount.toString()), 0),
                    pendingRequests.data[0]?.currency || 'USD'
                  )}
                </div>
              </CardContent>
            </Card>
            <Card>
              <CardHeader className="pb-3">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                  {t('Total Coins Pending')}
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-2xl font-bold flex items-center gap-1">
                  <Coins className="h-5 w-5" />
                  {pendingRequests.data.reduce((sum: number, req: CoinPurchase) => sum + req.coins_amount, 0)}
                </div>
              </CardContent>
            </Card>
          </div>
        )}

        {/* Requests Table */}
        <Card>
          <CardHeader>
            <CardTitle>{t('Pending Coin Purchase Requests')}</CardTitle>
          </CardHeader>
          <CardContent>
            {pendingRequests?.data && pendingRequests.data.length > 0 ? (
              <>
                <div className="rounded-md border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>{t('Store')}</TableHead>
                        <TableHead>{t('User')}</TableHead>
                        <TableHead>{t('Coins')}</TableHead>
                        <TableHead>{t('Amount')}</TableHead>
                        <TableHead>{t('Receipt Number')}</TableHead>
                        <TableHead>{t('Notes')}</TableHead>
                        <TableHead>{t('Date')}</TableHead>
                        <TableHead className="text-right">{t('Actions')}</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {pendingRequests.data.map((request: CoinPurchase) => (
                        <TableRow key={request.id}>
                          <TableCell>
                            <div className="flex items-center gap-2">
                              <Store className="h-4 w-4 text-muted-foreground" />
                              <span className="font-medium">{request.store?.name || `Store #${request.store_id}`}</span>
                            </div>
                          </TableCell>
                          <TableCell>
                            <div className="flex flex-col">
                              <span className="font-medium">{request.user?.name || 'N/A'}</span>
                              <span className="text-sm text-muted-foreground">{request.user?.email || ''}</span>
                            </div>
                          </TableCell>
                          <TableCell>
                            <div className="flex items-center gap-1">
                              <Coins className="h-4 w-4 text-yellow-500" />
                              <span className="font-semibold">{request.coins_amount}</span>
                            </div>
                          </TableCell>
                          <TableCell>
                            <div className="flex items-center gap-1">
                              <DollarSign className="h-4 w-4 text-green-500" />
                              <span className="font-medium">{formatCurrency(request.amount, request.currency)}</span>
                            </div>
                          </TableCell>
                          <TableCell>
                            {request.receipt_number ? (
                              <Badge variant="outline">{request.receipt_number}</Badge>
                            ) : (
                              <span className="text-muted-foreground text-sm">{t('No receipt number')}</span>
                            )}
                          </TableCell>
                          <TableCell className="max-w-xs">
                            <div className="space-y-1">
                              {request.receipt_notes && (
                                <p className="text-sm text-muted-foreground truncate" title={request.receipt_notes}>
                                  {request.receipt_notes}
                                </p>
                              )}
                              {request.notes && (
                                <p className="text-xs text-muted-foreground truncate" title={request.notes}>
                                  {request.notes}
                                </p>
                              )}
                            </div>
                          </TableCell>
                          <TableCell>
                            <span className="text-sm">{formatDate(request.created_at)}</span>
                          </TableCell>
                          <TableCell className="text-right">
                            <div className="flex justify-end gap-2">
                              <Button
                                size="sm"
                                variant="default"
                                onClick={() => handleApprove(request.id)}
                                className="bg-green-600 hover:bg-green-700"
                              >
                                <Check className="h-4 w-4 mr-1" />
                                {t('Approve')}
                              </Button>
                              <Dialog open={rejectDialogOpen === request.id} onOpenChange={(open) => {
                                setRejectDialogOpen(open ? request.id : null);
                                if (!open) setRejectionReason('');
                              }}>
                                <DialogTrigger asChild>
                                  <Button
                                    size="sm"
                                    variant="destructive"
                                  >
                                    <X className="h-4 w-4 mr-1" />
                                    {t('Reject')}
                                  </Button>
                                </DialogTrigger>
                                <DialogContent>
                                  <DialogHeader>
                                    <DialogTitle>{t('Reject Coin Purchase Request')}</DialogTitle>
                                    <DialogDescription>
                                      {t('Are you sure you want to reject this request? Please provide a reason (optional).')}
                                    </DialogDescription>
                                  </DialogHeader>
                                  <div className="space-y-4 py-4">
                                    <div className="space-y-2">
                                      <Label htmlFor="rejection_reason">{t('Rejection Reason')} ({t('Optional')})</Label>
                                      <Textarea
                                        id="rejection_reason"
                                        placeholder={t('Enter rejection reason...')}
                                        value={rejectionReason}
                                        onChange={(e) => setRejectionReason(e.target.value)}
                                        rows={4}
                                      />
                                    </div>
                                  </div>
                                  <DialogFooter>
                                    <Button
                                      variant="outline"
                                      onClick={() => {
                                        setRejectDialogOpen(null);
                                        setRejectionReason('');
                                      }}
                                    >
                                      {t('Cancel')}
                                    </Button>
                                    <Button
                                      variant="destructive"
                                      onClick={() => handleReject(request.id)}
                                    >
                                      {t('Reject Request')}
                                    </Button>
                                  </DialogFooter>
                                </DialogContent>
                              </Dialog>
                            </div>
                          </TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </div>

                {/* Pagination */}
                {pendingRequests.links && pendingRequests.links.length > 3 && (
                  <div className="flex items-center justify-between mt-4">
                    <div className="text-sm text-muted-foreground">
                      {t('Showing :from to :to of :total results', {
                        from: pendingRequests.from,
                        to: pendingRequests.to,
                        total: pendingRequests.total,
                      })}
                    </div>
                    <div className="flex gap-2">
                      {pendingRequests.links.map((link: any, index: number) => (
                        <Button
                          key={index}
                          variant={link.active ? 'default' : 'outline'}
                          size="sm"
                          disabled={!link.url}
                          onClick={() => link.url && router.get(link.url, {}, { preserveState: true, preserveScroll: true })}
                          dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                      ))}
                    </div>
                  </div>
                )}
              </>
            ) : (
              <div className="text-center py-12">
                <AlertCircle className="h-12 w-12 text-muted-foreground mx-auto mb-4" />
                <h3 className="text-lg font-semibold mb-2">{t('No Pending Requests')}</h3>
                <p className="text-muted-foreground">{t('There are no pending coin purchase requests at the moment.')}</p>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </PageTemplate>
  );
}
