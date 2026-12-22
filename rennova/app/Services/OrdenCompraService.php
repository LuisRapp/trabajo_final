<?php

namespace App\Services;

use App\Models\Insumo;
use App\Models\MovimientoStock;
use App\Models\OrdenCompra;
use App\Models\OrdenCompraItem;
use App\Models\PropuestaAsignacion;
use App\Models\PropuestaCompraMantenimiento;
use Illuminate\Support\Facades\DB;

/**
 * Órdenes de compra.
 *
 * La orden es el documento que respalda la compra: se emite con lo que falta y
 * el precio estimado, y se cierra cuando llega (o cuando se decide no esperar
 * más). Lo recibido y los totales se derivan de los movimientos de stock.
 */
class OrdenCompraService
{
    /**
     * Crea la orden a partir de los insumos tildados de una propuesta que no
     * alcanza con el stock. Devuelve null si no hay nada que comprar.
     */
    public function crearDesdePropuesta(PropuestaAsignacion $propuesta, ?int $proveedorId = null, ?string $notas = null): ?OrdenCompra
    {
        $existente = OrdenCompra::query()
            ->where('origen_tipo', 'propuesta_asignacion')
            ->where('origen_id', $propuesta->id_allocation_proposal)
            ->first();

        if ($existente) {
            return $existente;
        }

        $propuesta->loadMissing(['proposedInsumos.insumo.unidadMedida']);

        $aComprar = $propuesta->proposedInsumos->filter(
            fn ($row) => $row->selected && (float) ($row->cantidad_a_comprar ?? 0) > 0
        );

        if ($aComprar->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($propuesta, $aComprar, $proveedorId, $notas) {
            $orden = OrdenCompra::create([
                'origen_tipo' => 'propuesta_asignacion',
                'origen_id' => $propuesta->id_allocation_proposal,
                'id_proveedor' => $proveedorId,
                'fecha_envio' => now(),
                'notas' => $notas,
            ]);

            $orden->update(['numero' => 'OC-'.str_pad((string) $orden->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($aComprar as $row) {
                OrdenCompraItem::create([
                    'id_orden_compra' => $orden->id,
                    'id_insumo' => (int) $row->id_insumo,
                    'cantidad_pedida' => (float) $row->cantidad_a_comprar,
                ]);
            }

            return $orden->fresh(['items', 'movimientos']);
        });
    }

    /**
     * Crea la orden de compra real desde la propuesta de compra de un
     * mantenimiento: los ítems son los faltantes del kit. Idempotente por
     * origen; hereda el flujo de recepción y cierre del módulo.
     */
    public function crearDesdePropuestaMantenimiento(PropuestaCompraMantenimiento $propuesta): ?OrdenCompra
    {
        $existente = OrdenCompra::query()
            ->where('origen_tipo', 'propuesta_compra_mantenimiento')
            ->where('origen_id', $propuesta->id_propuesta_compra_mantenimiento)
            ->first();

        if ($existente) {
            return $existente;
        }

        $propuesta->loadMissing(['insumos.insumo.unidadMedida']);

        $aComprar = $propuesta->insumos->filter(fn ($row) => (float) $row->faltante > 0);

        if ($aComprar->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($propuesta, $aComprar) {
            $orden = OrdenCompra::create([
                'origen_tipo' => 'propuesta_compra_mantenimiento',
                'origen_id' => $propuesta->id_propuesta_compra_mantenimiento,
                'fecha_envio' => now(),
                'notas' => 'Faltantes de kit - Mantenimiento #'.$propuesta->id_mantenimiento,
            ]);

            $orden->update(['numero' => 'OC-'.str_pad((string) $orden->id, 6, '0', STR_PAD_LEFT)]);

            foreach ($aComprar as $row) {
                OrdenCompraItem::create([
                    'id_orden_compra' => $orden->id,
                    'id_insumo' => (int) $row->id_insumo,
                    'cantidad_pedida' => (float) $row->faltante,
                ]);
            }

            return $orden->fresh(['items', 'movimientos']);
        });
    }

    /**
     * Registra la recepción de una línea: crea el ingreso de stock imputado a
     * la orden. Se puede recibir en varias entregas y a precios distintos.
     *
     * @return array{movimiento: MovimientoStock, lote: \App\Models\LoteInventario}
     */
    public function registrarRecepcion(OrdenCompra $orden, int $insumoId, float $cantidad, float $precioUnitario, ?string $fecha = null): array
    {
        if ($orden->estaCerrada()) {
            throw new \RuntimeException('La orden está cerrada: no se pueden registrar más recepciones.');
        }

        $item = $orden->items()->where('id_insumo', $insumoId)->first();
        if (! $item) {
            throw new \RuntimeException('Ese insumo no pertenece a la orden.');
        }

        if ($cantidad <= 0) {
            throw new \RuntimeException('La cantidad recibida tiene que ser mayor a cero.');
        }

        if ($precioUnitario <= 0) {
            throw new \RuntimeException('El precio es obligatorio para un ingreso con orden de compra.');
        }

        $insumo = Insumo::find($insumoId);
        if (! $insumo) {
            throw new \RuntimeException('El insumo no existe.');
        }

        return InventarioService::registrarEntrada(
            $insumoId,
            $cantidad,
            $precioUnitario,
            [
                'id_proveedor' => $orden->id_proveedor,
                'motivo' => 'Recepción orden de compra '.$orden->numero,
                'observaciones' => 'Recepción OC '.$orden->numero,
                'id_orden_compra' => $orden->id,
            ],
            $fecha
        );
    }

    /**
     * Cierre manual: es la decisión de no esperar más mercadería.
     */
    public function cerrar(OrdenCompra $orden): void
    {
        if ($orden->estaCerrada()) {
            return;
        }

        $orden->update(['fecha_cierre' => now()]);
    }

    /**
     * Reabrir: corregir un cierre hecho por error. Vuelve a aceptar recepciones.
     */
    public function reabrir(OrdenCompra $orden): void
    {
        if (! $orden->estaCerrada()) {
            return;
        }

        $orden->update(['fecha_cierre' => null]);
    }
}
