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
        Schema::create('dropshipping_fees', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // اسم الفات
            $table->text('description')->nullable(); // وصف الفات
            $table->boolean('is_active')->default(true); // نشط/غير نشط
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); // من أنشأه
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dropshipping_fees');
    }
};
