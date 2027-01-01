<?php

namespace App\Console\Commands;

use App\Services\ProcesoMantenimientoService;
use Illuminate\Console\Command;

class LimpiarMantenimientosDuplicados extends Command
{
    protected $signature = 'mantenimiento:limpiar-duplicados';

    protected $description = 'Deja una sola orden de mantenimiento abierta por maquinaria (borrado logico de las de mas)';

    public function handle(ProcesoMantenimientoService $servicio): int
    {
        $this->info('Buscando ordenes abiertas duplicadas por maquinaria...');

        $resultado = $servicio->limpiarOrdenesDuplicadas();

        if ($resultado['borradas'] === 0) {
            $this->info('No hay duplicados: cada maquinaria tiene a lo sumo una orden abierta.');

            return self::SUCCESS;
        }

        foreach ($resultado['detalle'] as $fila) {
            $this->info("Maquinaria {$fila['id_maquinaria']}: se conserva la orden #{$fila['conservada']} ({$fila['estado_conservada']}).");

            foreach ($fila['borradas'] as $idBorrada) {
                $this->warn("  - Orden #{$idBorrada} borrada logicamente.");
            }
        }

        $this->info("Listo: {$resultado['borradas']} orden(es) duplicada(s) borrada(s) logicamente.");

        return self::SUCCESS;
    }
}
