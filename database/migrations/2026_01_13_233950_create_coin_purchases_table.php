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
        Schema::create('coin_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->integer('coins_amount'); // عدد الكوينز المشتراة
            $table->decimal('amount', 10, 2); // المبلغ المدفوع
            $table->string('currency', 10)->default('USD');
            $table->string('payment_method'); // stripe, paypal, manual, etc.
            $table->string('payment_gateway')->nullable(); // اسم بوابة الدفع
            $table->string('payment_id')->nullable(); // ID من بوابة الدفع
            $table->string('transaction_id')->nullable(); // Transaction ID
            $table->enum('status', ['pending', 'completed', 'failed', 'cancelled'])->default('pending');
            $table->text('payment_data')->nullable(); // بيانات إضافية من بوابة الدفع (JSON)
            $table->text('notes')->nullable();
            $table->timestamps();
            
            $table->index(['store_id', 'status']);
            $table->index(['user_id', 'status']);
            $table->index('payment_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('coin_purchases');
    }
};
