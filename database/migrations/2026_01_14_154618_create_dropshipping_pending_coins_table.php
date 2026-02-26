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
        Schema::create('dropshipping_pending_coins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dropshipping_order_id')->constrained('dropshipping_orders')->onDelete('cascade');
            $table->foreignId('reseller_store_id')->constrained('stores')->onDelete('cascade');
            $table->integer('coins_amount');
            $table->enum('type', ['profit', 'commission']);
            $table->enum('status', ['pending', 'released', 'cancelled'])->default('pending');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            
            $table->index('status');
            $table->index('reseller_store_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dropshipping_pending_coins');
    }
};
