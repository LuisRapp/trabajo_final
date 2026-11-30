<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordenes_compra', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 30)->nullable()->unique();

            // Origen por referencia: propuesta_asignacion | mantenimiento | manual.
            // Si aparece otro origen no hay que tocar el esquema.
            $table->string('origen_tipo', 40);
            $table->unsignedBigInteger('origen_id')->nullable();

            $table->unsignedBigInteger('id_proveedor')->nullable();
            $table->timestamp('fecha_envio');
            // El cierre es una decisión explícita. El resto del estado se deriva.
            $table->timestamp('fecha_cierre')->nullable();
            $table->string('notas', 500)->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->foreign('id_proveedor')->references('id_proveedor')->on('proveedores')->nullOnDelete();
            $table->index(['origen_tipo', 'origen_id'], 'idx_oc_origen');
            $table->index('fecha_envio', 'idx_oc_fecha_envio');
        });

        Schema::create('orden_compra_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_orden_compra');
            $table->unsignedBigInteger('id_insumo');

            // Lo que se pidió. Lo recibido y el precio real se derivan de los
            // movimientos de stock imputados a esta orden.
            $table->decimal('cantidad_pedida', 12, 2);
            $table->decimal('precio_estimado', 12, 2)->nullable();

            $table->timestamps();

            $table->foreign('id_orden_compra')->references('id')->on('ordenes_compra')->cascadeOnDelete();
            $table->foreign('id_insumo')->references('id_insumo')->on('insumos');
            $table->unique(['id_orden_compra', 'id_insumo'], 'uq_oc_item');
        });

        Schema::table('movimiento_stocks', function (Blueprint $table) {
            // Nullable a propósito: una compra urgente puede entrar sin orden.
            $table->unsignedBigInteger('id_orden_compra')->nullable()->after('id_parte_diario');

            $table->foreign('id_orden_compra')->references('id')->on('ordenes_compra')->nullOnDelete();
            $table->index('id_orden_compra', 'idx_mov_stock_orden');
        });
    }

    public function down(): void
    {
        Schema::table('movimiento_stocks', function (Blueprint $table) {
            $table->dropForeign(['id_orden_compra']);
            $table->dropIndex('idx_mov_stock_orden');
            $table->dropColumn('id_orden_compra');
        });

        Schema::dropIfExists('orden_compra_items');
        Schema::dropIfExists('ordenes_compra');
    }
};
