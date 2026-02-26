<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dropshipping_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->onDelete('cascade');
            $table->foreignId('supplier_product_id')->constrained('products')->onDelete('cascade');
            $table->foreignId('supplier_store_id')->constrained('stores')->onDelete('cascade');
            $table->foreignId('reseller_store_id')->constrained('stores')->onDelete('cascade');
            
            // الأسعار الأصلية
            $table->decimal('supplier_price', 10, 2);
            $table->string('supplier_currency', 10);
            $table->decimal('reseller_price', 10, 2);
            $table->string('reseller_currency', 10);
            
            // الأسعار بالدولار
            $table->decimal('supplier_price_usd', 10, 2);
            $table->decimal('reseller_price_usd', 10, 2);
            
            // الأرباح والعمولة بالدولار
            $table->decimal('profit_amount_usd', 10, 2);
            $table->decimal('commission_amount_usd', 10, 2);
            
            // الكوينز المعلقة
            $table->integer('profit_coins')->default(0);
            $table->integer('commission_coins')->default(0);
            
            // أسعار الصرف
            $table->decimal('exchange_rate_supplier', 10, 6);
            $table->decimal('exchange_rate_reseller', 10, 6);
            $table->timestamp('exchange_rate_timestamp');
            
            // الحالة
            $table->enum('status', ['pending_confirmation', 'confirmed', 'shipped', 'delivered', 'cancelled'])->default('pending_confirmation');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            
            $table->timestamps();
            
            $table->index('status');
            $table->index('supplier_store_id');
            $table->index('reseller_store_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dropshipping_orders');
    }
};
