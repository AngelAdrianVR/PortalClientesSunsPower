<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stub para entornos frescos de pruebas: en la BD compartida con el ERP
     * la tabla `service_order_evidences` ya existe y esta migración no hace nada.
     */
    public function up(): void
    {
        if (Schema::hasTable('service_order_evidences')) {
            return;
        }

        Schema::create('service_order_evidences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('service_order_id')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->text('comment')->nullable();
            $table->boolean('allows_multiple')->default(false);
            $table->integer('order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // No-op: tabla administrada por el ERP.
    }
};
