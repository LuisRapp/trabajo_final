<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Orden de compra.
 *
 * Solo se guardan los hechos: origen, proveedor, fecha de envío y fecha de
 * cierre. El estado, lo recibido y los totales se derivan de los ítems y de los
 * movimientos de stock imputados, para que no puedan desincronizarse.
 */
class OrdenCompra extends Model
{
    use HasFactory, SoftDeletes;

    public const ESTADO_ENVIADA = 'enviada';

    public const ESTADO_PARCIAL = 'recibida_parcial';

    public const ESTADO_RECIBIDA = 'recibida';

    public const ESTADO_CERRADA = 'cerrada';

    protected $table = 'ordenes_compra';

    protected $fillable = [
        'numero',
        'origen_tipo',
        'origen_id',
        'id_proveedor',
        'fecha_envio',
        'fecha_cierre',
        'notas',
    ];

    protected $casts = [
        'fecha_envio' => 'datetime',
        'fecha_cierre' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(OrdenCompraItem::class, 'id_orden_compra');
    }

    public function proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'id_proveedor', 'id_proveedor');
    }

    /**
     * Movimientos de stock imputados a esta orden (las recepciones).
     */
    public function movimientos()
    {
        return $this->hasMany(MovimientoStock::class, 'id_orden_compra', 'id');
    }

    /**
     * Estado derivado. `cerrada` gana sobre todo lo demás porque es la decisión
     * explícita de quien compró.
     *
     * Regla exacta de "recibida": TODOS los ítems recibieron al menos lo pedido
     * (>=). Recibir de más está permitido y se muestra como sobrante; si falta
     * aunque sea una unidad de un ítem, es "recibida parcial".
     */
    public function getEstadoAttribute(): string
    {
        if ($this->fecha_cierre !== null) {
            return self::ESTADO_CERRADA;
        }

        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        if ($items->isEmpty()) {
            return self::ESTADO_ENVIADA;
        }

        $movimientos = $this->relationLoaded('movimientos') ? $this->movimientos : $this->movimientos()->get();
        $recibido = $movimientos->where('tipo', 'entrada')->groupBy('id_insumo')->map->sum('cantidad');

        if ($recibido->isEmpty()) {
            return self::ESTADO_ENVIADA;
        }

        $completa = $items->every(function (OrdenCompraItem $item) use ($recibido) {
            return (float) ($recibido[$item->id_insumo] ?? 0) >= (float) $item->cantidad_pedida;
        });

        return $completa ? self::ESTADO_RECIBIDA : self::ESTADO_PARCIAL;
    }

    /**
     * Estados posibles, para filtros y etiquetas.
     *
     * @return array<string, string>
     */
    public static function estados(): array
    {
        return [
            self::ESTADO_ENVIADA => 'Enviada',
            self::ESTADO_PARCIAL => 'Recibida parcial',
            self::ESTADO_RECIBIDA => 'Recibida',
            self::ESTADO_CERRADA => 'Cerrada',
        ];
    }

    public function getEstadoLabelAttribute(): string
    {
        return self::estados()[$this->estado] ?? (string) $this->estado;
    }

    public function getTotalEstimadoAttribute(): float
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();

        return round($items->sum(fn (OrdenCompraItem $item) => (float) $item->cantidad_pedida * (float) ($item->precio_estimado ?? 0)), 2);
    }

    public function getTotalRealAttribute(): float
    {
        $movimientos = $this->relationLoaded('movimientos') ? $this->movimientos : $this->movimientos()->get();

        // Se suma cantidad x precio de cada ingreso, nunca el promedio redondeado
        // por la cantidad total: así el total no arrastra error de redondeo.
        return round($movimientos
            ->where('tipo', 'entrada')
            ->sum(fn (MovimientoStock $movimiento) => (float) $movimiento->cantidad * (float) ($movimiento->precio_unitario ?? 0)), 2);
    }

    /**
     * ¿Queda algo por recibir?
     */
    public function getPendienteAttribute(): bool
    {
        return $this->estado !== self::ESTADO_CERRADA
            && $this->estado !== self::ESTADO_RECIBIDA;
    }

    public function estaCerrada(): bool
    {
        return $this->fecha_cierre !== null;
    }
}
