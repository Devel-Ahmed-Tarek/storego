<?php

namespace App\Console\Commands;

use App\Models\DropshippingOrder;
use App\Models\Order;
use App\Services\SideupService;
use App\Services\DropshippingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncSideupStatuses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sideup:sync-statuses 
                            {--type=all : Type of orders to sync (dropshipping, regular, all)}
                            {--limit=100 : Maximum number of orders to process}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync shipment statuses from SideUp API for all active shipments';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $type = $this->option('type');
        $limit = (int) $this->option('limit');
        
        $this->info('Starting SideUp status sync...');
        $this->info("Type: {$type}, Limit: {$limit}");
        
        $totalUpdated = 0;
        $totalErrors = 0;

        try {
            $sideupService = app(SideupService::class);

            // Sync Dropshipping Orders
            if ($type === 'all' || $type === 'dropshipping') {
                $result = $this->syncDropshippingOrders($sideupService, $limit);
                $totalUpdated += $result['updated'];
                $totalErrors += $result['errors'];
            }

            // Sync Regular Orders
            if ($type === 'all' || $type === 'regular') {
                $result = $this->syncRegularOrders($sideupService, $limit);
                $totalUpdated += $result['updated'];
                $totalErrors += $result['errors'];
            }

            $this->info("Sync completed! Updated: {$totalUpdated}, Errors: {$totalErrors}");
            
            Log::info('SideUp status sync completed', [
                'updated' => $totalUpdated,
                'errors' => $totalErrors,
            ]);

        } catch (\Exception $e) {
            $this->error('Sync failed: ' . $e->getMessage());
            Log::error('SideUp status sync failed', ['error' => $e->getMessage()]);
        }

        return Command::SUCCESS;
    }

    /**
     * Sync dropshipping orders
     * IMPORTANT: When status becomes "delivered", this automatically distributes profits
     */
    protected function syncDropshippingOrders(SideupService $sideupService, int $limit): array
    {
        $updated = 0;
        $errors = 0;
        $profitsDistributed = 0;

        // Get all dropshipping orders that are synced with SideUp and not yet delivered/cancelled
        $orders = DropshippingOrder::whereNotNull('sideup_shipment_code')
            ->whereNotIn('sideup_status', ['delivered', 'cancelled', 'returned'])
            ->whereNotIn('status', ['delivered', 'cancelled'])
            ->orderBy('sideup_synced_at', 'asc')
            ->limit($limit)
            ->get();

        $this->info("Found {$orders->count()} dropshipping orders to sync");

        $bar = $this->output->createProgressBar($orders->count());
        $bar->start();

        $dropshippingService = app(DropshippingService::class);

        foreach ($orders as $order) {
            try {
                $result = $sideupService->getOrderByShipmentCode($order->sideup_shipment_code);

                if ($result['success'] && isset($result['data']['status'])) {
                    $newStatus = $result['data']['status'];
                    $oldStatus = $order->sideup_status;

                    if ($newStatus !== $oldStatus) {
                        $order->sideup_status = $newStatus;
                        
                        // Update local status based on SideUp status
                        $this->updateDropshippingOrderStatus($order, $newStatus);
                        
                        $order->save();
                        $updated++;

                        // CRITICAL: When delivered, automatically distribute profits
                        // This is the ONLY way to confirm delivery for SideUp-synced orders
                        if ($newStatus === 'delivered' && $order->status === 'delivered') {
                            try {
                                $dropshippingService->confirmDelivery($order);
                                $profitsDistributed++;
                                
                                Log::info('Profits distributed for delivered dropshipping order', [
                                    'order_id' => $order->id,
                                    'shipment_code' => $order->sideup_shipment_code,
                                    'profit_coins' => $order->profit_coins,
                                ]);
                            } catch (\Exception $e) {
                                Log::error('Failed to distribute profits for dropshipping order', [
                                    'order_id' => $order->id,
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        }

                        Log::info('Dropshipping order status updated', [
                            'order_id' => $order->id,
                            'shipment_code' => $order->sideup_shipment_code,
                            'old_status' => $oldStatus,
                            'new_status' => $newStatus,
                        ]);
                    }
                }
            } catch (\Exception $e) {
                $errors++;
                Log::warning('Failed to sync dropshipping order', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        
        if ($profitsDistributed > 0) {
            $this->info("Profits distributed for {$profitsDistributed} delivered orders");
        }

        return ['updated' => $updated, 'errors' => $errors];
    }

    /**
     * Sync regular orders
     */
    protected function syncRegularOrders(SideupService $sideupService, int $limit): array
    {
        $updated = 0;
        $errors = 0;

        // Get all regular orders that are synced with SideUp and not yet delivered/cancelled
        $orders = Order::whereNotNull('sideup_shipment_code')
            ->whereNotIn('sideup_status', ['delivered', 'cancelled', 'returned'])
            ->whereNotIn('status', ['delivered', 'cancelled'])
            ->orderBy('sideup_synced_at', 'asc')
            ->limit($limit)
            ->get();

        $this->info("Found {$orders->count()} regular orders to sync");

        $bar = $this->output->createProgressBar($orders->count());
        $bar->start();

        foreach ($orders as $order) {
            try {
                $result = $sideupService->getOrderByShipmentCode($order->sideup_shipment_code);

                if ($result['success'] && isset($result['data']['status'])) {
                    $newStatus = $result['data']['status'];
                    $oldStatus = $order->sideup_status;

                    if ($newStatus !== $oldStatus) {
                        $order->sideup_status = $newStatus;
                        
                        // Update local status based on SideUp status
                        $this->updateRegularOrderStatus($order, $newStatus);
                        
                        $order->save();
                        $updated++;

                        Log::info('Regular order status updated', [
                            'order_id' => $order->id,
                            'shipment_code' => $order->sideup_shipment_code,
                            'old_status' => $oldStatus,
                            'new_status' => $newStatus,
                        ]);
                    }
                }
            } catch (\Exception $e) {
                $errors++;
                Log::warning('Failed to sync regular order', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        return ['updated' => $updated, 'errors' => $errors];
    }

    /**
     * Update dropshipping order status based on SideUp status
     */
    protected function updateDropshippingOrderStatus(DropshippingOrder $order, string $sideupStatus): void
    {
        $statusMapping = [
            'to_be_assigned' => 'shipped',
            'to_be_picked' => 'shipped',
            'picked_up' => 'shipped',
            'in_transit' => 'shipped',
            'out_for_delivery' => 'shipped',
            'delivered' => 'delivered',
            'returned' => 'shipped', // Keep as shipped, admin will handle manually
            'cancelled' => 'cancelled',
        ];

        if (isset($statusMapping[$sideupStatus])) {
            $newLocalStatus = $statusMapping[$sideupStatus];
            
            if ($order->status !== $newLocalStatus) {
                $order->status = $newLocalStatus;

                // Update timestamps
                if ($newLocalStatus === 'delivered' && !$order->delivered_at) {
                    $order->delivered_at = now();
                }
            }
        }
    }

    /**
     * Update regular order status based on SideUp status
     */
    protected function updateRegularOrderStatus(Order $order, string $sideupStatus): void
    {
        $statusMapping = [
            'to_be_assigned' => 'processing',
            'to_be_picked' => 'processing',
            'picked_up' => 'shipped',
            'in_transit' => 'shipped',
            'out_for_delivery' => 'shipped',
            'delivered' => 'delivered',
            'returned' => 'returned',
            'cancelled' => 'cancelled',
        ];

        if (isset($statusMapping[$sideupStatus])) {
            $newLocalStatus = $statusMapping[$sideupStatus];
            
            if ($order->status !== $newLocalStatus) {
                $order->status = $newLocalStatus;

                // Update timestamps
                if ($newLocalStatus === 'shipped' && !$order->shipped_at) {
                    $order->shipped_at = now();
                } elseif ($newLocalStatus === 'delivered' && !$order->delivered_at) {
                    $order->delivered_at = now();
                }
            }
        }
    }
}
