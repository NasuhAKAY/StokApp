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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('channel');
            $table->string('external_order_no');
            $table->string('external_package_id');
            $table->string('status')->default('open');
            $table->string('customer_name')->nullable();
            $table->string('cargo_company')->nullable();
            $table->string('cargo_tracking_no')->nullable();
            $table->json('raw_json')->nullable();
            $table->timestamps();

            $table->unique(['channel', 'external_package_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
