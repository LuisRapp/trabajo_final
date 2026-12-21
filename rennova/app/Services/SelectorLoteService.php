<?php

namespace App\Services;

use App\Models\Lote;

/**
 * Acceso a datos del selector de lote del panel.
 *
 * Concentra las consultas fuera del componente Livewire, segun la
 * arquitectura de capas: el componente queda con interaccion y validacion.
 */
class SelectorLoteService
{
    /**
     * Lotes activos para el selector, del mas reciente al mas viejo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function lotesActivos(): array
    {
        return Lote::query()
            ->whereIn('estado', ['activo', 'en_proceso'])
            ->orderByDesc('created_at')
            ->get()
            ->toArray();
    }

    /**
     * Busca un lote por su identificador.
     */
    public function buscarLote(int $idLote): ?Lote
    {
        return Lote::query()->where('id_lote', $idLote)->first();
    }
}
