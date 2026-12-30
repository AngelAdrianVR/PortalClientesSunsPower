<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stub para entornos frescos de pruebas: en la BD compartida con el ERP
     * estas tablas ya existen y esta migración no hace nada.
     */
    public function up(): void
    {
        if (! Schema::hasTable('products')) {
            Schema::create('products', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('sku')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_order_breakdowns')) {
            Schema::create('service_order_breakdowns', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('service_order_id')->unique();
                $table->string('status')->default('draft');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->string('public_token', 64)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_order_breakdown_items')) {
            Schema::create('service_order_breakdown_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('service_order_breakdown_id');
                $table->unsignedBigInteger('product_id')->nullable();
                $table->decimal('quantity', 10, 2)->default(0);
                $table->string('unit', 20)->default('pieza');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_order_breakdown_signatures')) {
            Schema::create('service_order_breakdown_signatures', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('service_order_breakdown_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action');
                $table->string('signer_name')->nullable();
                $table->string('position')->nullable();
                $table->string('signature_path');
                $table->timestamp('signed_at')->nullable();
                $table->text('notes')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // No-op: tablas administradas por el ERP.
    }
};
