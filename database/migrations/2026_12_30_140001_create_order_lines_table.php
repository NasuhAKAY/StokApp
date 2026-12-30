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
        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // Ürün silinirse satır korunur; product_id null olur.
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // Satır oluşturulurken ürünün barkodundan kopyalanan anlık görüntü.
            $table->string('barcode')->nullable();
            $table->integer('qty');
            $table->decimal('unit_price', 10, 2)->nullable();
            $table->integer('scanned_qty')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_lines');
    }
};
