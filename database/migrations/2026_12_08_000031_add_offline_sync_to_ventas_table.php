<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas sin conexión: cada venta puede traer un UUID generado en el
 * navegador (idempotencia), su origen (ONLINE / OFFLINE), la hora real en la
 * sucursal, cuándo llegó al servidor y una observación cuando al sincronizar
 * hubo diferencias (stock, precio, caja cerrada...). Solo agrega columnas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ventas', 'uuid_cliente')) {
            return;
        }

        Schema::table('ventas', function (Blueprint $table): void {
            $table->uuid('uuid_cliente')->nullable()->unique();
            $table->string('origen', 10)->default('ONLINE');
            $table->timestampTz('fecha_venta_local')->nullable();
            $table->timestampTz('sincronizado_el')->nullable();
            $table->string('observacion', 255)->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('ventas', 'uuid_cliente')) {
            return;
        }

        Schema::table('ventas', function (Blueprint $table): void {
            $table->dropUnique(['uuid_cliente']);
            $table->dropColumn(['uuid_cliente', 'origen', 'fecha_venta_local', 'sincronizado_el', 'observacion']);
        });
    }
};
