<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class Mantenimiento extends Model implements Auditable
{
    use HasFactory;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    /**
     * Estados que cuentan como orden abierta (regla única del dominio).
     * Una orden vencida sigue abierta hasta reprogramarse o completarse.
     */
    public const ESTADOS_ABIERTOS = ['programado', 'en curso', 'vencido'];

    protected $table = 'mantenimientos';

    protected $primaryKey = 'id_mantenimiento';

    protected $fillable = [
        'id_maquinaria',
        'id_tipo_mantenimiento',
        'fecha_inicio',
        'fecha_programada',
        'fecha_fin',
        'costo_total',
        'estado',
        'toneladas_snapshot',
        'costo_mano_obra',
    ];

    public function maquinaria()
    {
        return $this->belongsTo(Maquinaria::class, 'id_maquinaria');
    }

    public function tipoMantenimiento()
    {
        return $this->belongsTo(TipoMantenimiento::class, 'id_tipo_mantenimiento');
    }

    public function mantenimientoInsumos()
    {
        return $this->hasMany(MantenimientoInsumo::class, 'id_mantenimiento');
    }

    public function empleados()
    {
        return $this->belongsToMany(
            Empleado::class,
            'mantenimiento_empleado',
            'id_mantenimiento',
            'id_empleado'
        )->withPivot('rol_origen')->withTimestamps();
    }

    /**
     * Órdenes abiertas: programado, en curso o vencido.
     */
    public function scopeAbiertas(Builder $query): Builder
    {
        return $query->whereIn('estado', self::ESTADOS_ABIERTOS);
    }
}
