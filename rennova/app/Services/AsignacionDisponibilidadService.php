<?php

namespace App\Services;

use App\Enums\CapacidadCuadrilla;
use App\Models\Mantenimiento;
use Illuminate\Support\Facades\DB;

/**
 * Disponibilidad de recursos por capacidad de cuadrilla.
 *
 * Es la unica fuente de la regla "un recurso no puede estar en dos lotes
 * activos a la vez" para el motor de propuestas: aca se cuentan las maquinas y
 * personas libres, y de aca salen los ids ocupados que usa el selector de
 * candidatos.
 */
class AsignacionDisponibilidadService
{
    /**
     * Maquinas libres agrupadas por capacidad.
     *
     * @return array<string, int>
     */
    public function maquinasPorCapacidad(): array
    {
        $ocupadas = $this->maquinariasOcupadasIds();

        return DB::table('maquinarias as m')
            ->leftJoin('tipo_maquinarias as tm', 'tm.id_tipo_maquinaria', '=', 'm.id_tipo_maquinaria')
            ->whereNull('m.deleted_at')
            ->whereNull('tm.deleted_at')
            ->when($ocupadas !== [], fn ($q) => $q->whereNotIn('m.id_maquinaria', $ocupadas))
            ->get(['m.id_maquinaria', 'tm.nombre as tipo_nombre', 'tm.categoria'])
            ->map(fn ($row) => $row->categoria ?: CapacidadCuadrilla::inferirMaquina($row->tipo_nombre)?->value)
            ->filter()
            ->countBy()
            ->all();
    }

    /**
     * Personas libres agrupadas por capacidad.
     *
     * @return array<string, int>
     */
    public function personasPorCapacidad(): array
    {
        $ocupados = $this->empleadosOcupadosIds();

        return DB::table('empleados as e')
            ->leftJoin('roles_laborales as rl', 'rl.id_rol_laboral', '=', 'e.id_rol_laboral')
            ->whereNull('e.deleted_at')
            ->when($ocupados !== [], fn ($q) => $q->whereNotIn('e.id_empleado', $ocupados))
            ->get(['e.id_empleado', 'rl.nombre as rol_nombre', 'rl.comportamiento'])
            ->map(fn ($row) => $row->comportamiento ?: CapacidadCuadrilla::inferirPersona($row->rol_nombre)?->value)
            ->filter()
            ->countBy()
            ->all();
    }

    /**
     * @return array<int>
     */
    public function maquinariasOcupadasIds(): array
    {
        $ocupadas = DB::table('lote_maquinaria')
            ->join('lotes', 'lotes.id_lote', '=', 'lote_maquinaria.id_lote')
            ->whereNull('lotes.deleted_at')
            ->whereIn('lotes.estado', ['activo', 'en_proceso'])
            ->pluck('lote_maquinaria.id_maquinaria')
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        // Una maquina con orden de mantenimiento abierta (programado, en curso
        // o vencido) no entra a propuestas nuevas; la que ya esta asignada a un
        // lote activo sigue en su lote (no se saca).
        $ordenesAbiertas = Mantenimiento::abiertas()
            ->whereNotNull('id_maquinaria')
            ->pluck('id_maquinaria')
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();

        return array_unique(array_merge($ocupadas, $ordenesAbiertas));
    }

    /**
     * @return array<int>
     */
    public function empleadosOcupadosIds(): array
    {
        return DB::table('lote_empleado')
            ->join('lotes', 'lotes.id_lote', '=', 'lote_empleado.id_lote')
            ->whereNull('lotes.deleted_at')
            ->whereIn('lotes.estado', ['activo', 'en_proceso'])
            ->pluck('lote_empleado.id_empleado')
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
    }
}
