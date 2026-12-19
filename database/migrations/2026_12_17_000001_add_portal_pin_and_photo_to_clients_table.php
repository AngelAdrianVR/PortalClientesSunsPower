<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clients', 'portal_pin')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->string('portal_pin', 4)->nullable()->after('tax_id');

                $indexes = collect(Schema::getIndexes('clients'))->pluck('columns')->flatten()->all();
                if (! in_array('portal_pin', $indexes, true)) {
                    $table->unique('portal_pin');
                }
            });
        }

        if (! Schema::hasColumn('clients', 'portal_photo_path')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->string('portal_photo_path')->nullable()->after('portal_pin');
            });
        }

        // En bases de prueba del portal la tabla `service_orders` es un stub sin
        // esta columna; en la BD compartida ya la crea la migración del ERP.
        if (Schema::hasTable('service_orders') && ! Schema::hasColumn('service_orders', 'monitoring_credentials')) {
            Schema::table('service_orders', function (Blueprint $table) {
                $table->json('monitoring_credentials')->nullable();
            });
        }

        // Stub mínimo del ERP para que la vista de detalle de servicio funcione
        // en las pruebas del portal (en la BD compartida la tabla ya existe).
        if (! Schema::hasTable('contracts')) {
            Schema::create('contracts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('service_order_id')->nullable();
                $table->string('status')->nullable();
                $table->string('signed_url')->nullable();
                $table->dateTime('generated_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('clients', 'portal_pin')) {
            Schema::table('clients', function (Blueprint $table) {
                $indexes = collect(Schema::getIndexes('clients'))->pluck('columns')->flatten()->all();
                if (in_array('portal_pin', $indexes, true)) {
                    $table->dropUnique(['portal_pin']);
                }
                $table->dropColumn('portal_pin');
            });
        }

        if (Schema::hasColumn('clients', 'portal_photo_path')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->dropColumn('portal_photo_path');
            });
        }
    }
};
