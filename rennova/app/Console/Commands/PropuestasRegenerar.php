<?php

namespace App\Console\Commands;

use App\Models\Lote;
use App\Services\PropuestaAsignacionService;
use Illuminate\Console\Command;

/**
 * Regenera las propuestas de asignación de los lotes activos con tareas
 * planificadas.
 *
 * Corre todas las noches: la propuesta es una foto del momento, así que se
 * recalcula con los recursos libres de ese día.
 */
class PropuestasRegenerar extends Command
{
    protected $signature = 'propuestas:regenerar {--lote= : Regenerar un solo lote}';

    protected $description = 'Regenera las propuestas de asignación de los lotes activos con tareas planificadas.';

    public function handle(): int
    {
        $query = Lote::query()
            ->where('estado', 'activo')
            ->whereNull('deleted_at')
            ->whereHas('tareas', fn ($q) => $q->whereIn('estado', ['planificada', 'en_ejecucion']));

        if ($this->option('lote')) {
            $query->where('id_lote', (int) $this->option('lote'));
        }

        $regeneradas = 0;
        $conError = 0;

        foreach ($query->pluck('id_lote') as $idLote) {
            $resultado = PropuestaAsignacionService::generar((int) $idLote);

            if ($resultado['error']) {
                $conError++;
                $this->warn('Lote #'.$idLote.': '.$resultado['error']);

                continue;
            }

            $regeneradas++;
        }

        $this->info('Propuestas regeneradas: '.$regeneradas.'. Con error: '.$conError.'.');

        return self::SUCCESS;
    }
}
