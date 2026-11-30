<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class MovimientoStock extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $table = 'movimiento_stocks';

    protected $primaryKey = 'id_movimiento_stock';

    protected $fillable = [
        'id_insumo',
        'tipo',
        'cantidad',
        'fecha',
        'motivo',
        'precio_unitario',
        'id_lote_inventario',
        'costo_total_movimiento',
        'id_parte_diario',
        'id_orden_compra',
    ];

    protected $casts = [
        'fecha' => 'date',
        'cantidad' => 'decimal:2',
        'precio_unitario' => 'decimal:2',
        'costo_total_movimiento' => 'decimal:2',
    ];

    // Relaciones
    public function insumo()
    {
        return $this->belongsTo(Insumo::class, 'id_insumo');
    }

    public function loteInventario()
    {
        return $this->belongsTo(LoteInventario::class, 'id_lote_inventario');
    }

    public function ordenCompra()
    {
        return $this->belongsTo(OrdenCompra::class, 'id_orden_compra', 'id');
    }

    public function parteDiario()
    {
        return $this->belongsTo(ParteDiario::class, 'id_parte_diario');
    }

    /**
     * Filtra movimientos vinculados a un parte diario específico (directo o por coincidencia de fallback).
     */
    public function scopeDelParteDiario($query, int $parteDiarioId, ?string $fecha = null): void
    {
        $query->where(function ($q) use ($parteDiarioId, $fecha) {
            $q->where('id_parte_diario', $parteDiarioId)
                ->orWhere(function ($fallback) use ($parteDiarioId, $fecha) {
                    $fallback->whereNull('id_parte_diario')
                        ->where('motivo', 'LIKE', 'Parte Diario #'.$parteDiarioId.'%');
                    if ($fecha) {
                        $fallback->whereDate('fecha', $fecha);
                    }
                });
        });
    }
}
