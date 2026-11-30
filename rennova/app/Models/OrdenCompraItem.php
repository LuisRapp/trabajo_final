<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Línea de una orden de compra.
 *
 * Solo guarda lo pedido y el precio estimado al momento de emitirla. Lo
 * recibido y el precio real salen de los movimientos de stock imputados a la
 * orden: así no hay dos verdades.
 */
class OrdenCompraItem extends Model
{
    use HasFactory;

    protected $table = 'orden_compra_items';

    protected $fillable = [
        'id_orden_compra',
        'id_insumo',
        'cantidad_pedida',
        'precio_estimado',
    ];

    protected $casts = [
        'cantidad_pedida' => 'decimal:2',
        'precio_estimado' => 'decimal:2',
    ];

    public function orden()
    {
        return $this->belongsTo(OrdenCompra::class, 'id_orden_compra');
    }

    public function insumo()
    {
        return $this->belongsTo(Insumo::class, 'id_insumo', 'id_insumo');
    }

    public function cantidadRecibida(?iterable $movimientos = null): float
    {
        $movimientos ??= $this->orden?->movimientos ?? collect();

        return round(collect($movimientos)
            ->where('tipo', 'entrada')
            ->where('id_insumo', $this->id_insumo)
            ->sum(fn (MovimientoStock $movimiento) => (float) $movimiento->cantidad), 2);
    }

    /**
     * Precio real: promedio ponderado por cantidad de todas las recepciones.
     *
     * El "último precio" miente cuando la última entrega es un saldo chico a
     * otro valor; el promedio es lo que se pagó por unidad.
     */
    public function precioReal(?iterable $movimientos = null): ?float
    {
        $movimientos ??= $this->orden?->movimientos ?? collect();

        $recepciones = collect($movimientos)
            ->where('tipo', 'entrada')
            ->where('id_insumo', $this->id_insumo);

        $cantidad = $recepciones->sum(fn (MovimientoStock $movimiento) => (float) $movimiento->cantidad);
        if ($cantidad <= 0) {
            return null;
        }

        $importe = $recepciones->sum(fn (MovimientoStock $movimiento) => (float) $movimiento->cantidad * (float) ($movimiento->precio_unitario ?? 0));

        return round($importe / $cantidad, 2);
    }

    public function getPendienteAttribute(): float
    {
        return max(0.0, round((float) $this->cantidad_pedida - $this->cantidadRecibida(), 2));
    }
}
