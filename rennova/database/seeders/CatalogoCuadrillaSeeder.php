<?php

namespace Database\Seeders;

use App\Enums\CapacidadCuadrilla;
use App\Models\RolLaboral;
use App\Models\TipoMaquinaria;
use Illuminate\Database\Seeder;

/**
 * Catalogo de capacidades de cuadrilla.
 *
 * El motor de propuestas necesita saber que aporta cada tipo de maquinaria y
 * cada rol laboral. Sin esto, la seleccion vuelve a adivinar por el nombre.
 *
 * Es idempotente y respetuoso: crea los roles base si faltan y completa la
 * capacidad de las filas que todavia no la tienen. Nunca pisa una capacidad
 * ya declarada a mano.
 */
class CatalogoCuadrillaSeeder extends Seeder
{
    /**
     * Roles base, con la capacidad que aportan a la cuadrilla.
     *
     * @var array<int, array{nombre: string, comportamiento: string}>
     */
    private const ROLES = [
        ['nombre' => 'Operario de extracción', 'comportamiento' => 'extraccion'],
        ['nombre' => 'Operario de carga', 'comportamiento' => 'carga'],
        ['nombre' => 'Operario de corte', 'comportamiento' => 'corte_mecanico'],
        ['nombre' => 'Motosierrista', 'comportamiento' => 'corte_manual'],
        ['nombre' => 'Chofer', 'comportamiento' => 'transporte'],
        ['nombre' => 'Peón general', 'comportamiento' => 'apoyo'],
        ['nombre' => 'Capataz', 'comportamiento' => 'apoyo'],
    ];

    /**
     * Pistas por nombre para tipos de maquinaria que todavia no estan
     * categorizados. El orden importa: gana la primera coincidencia.
     *
     * @var array<string, array<int, string>>
     */
    private const PISTAS_MAQUINARIA = [
        'carga' => ['grua', 'grúa', 'cargadora', 'cargador'],
        'corte_mecanico' => ['procesador', 'harvester', 'cosechadora'],
        'extraccion' => ['skid', 'arrastr', 'forwarder', 'tractor'],
        'transporte' => ['camion', 'camión', 'transporte', 'tractora'],
    ];

    /**
     * Pistas por nombre para roles laborales que todavia no estan
     * categorizados.
     *
     * @var array<string, array<int, string>>
     */
    private const PISTAS_ROL = [
        'corte_manual' => ['motosierr', 'motosierra'],
        'corte_mecanico' => ['operario de corte', 'procesador', 'harvester'],
        'carga' => ['operario de carga', 'gruista', 'cargador'],
        'extraccion' => ['operario de extraccion', 'operario de extracción', 'skidder', 'arrastre', 'tractorista'],
        'transporte' => ['chofer', 'transport'],
        'apoyo' => ['peon', 'peón', 'ayudante', 'capataz', 'supervisor'],
    ];

    public function run(): void
    {
        $this->crearRolesBase();
        $this->completarRoles();
        $this->completarMaquinarias();
    }

    private function crearRolesBase(): void
    {
        foreach (self::ROLES as $rol) {
            $existente = RolLaboral::withTrashed()->where('nombre', $rol['nombre'])->first();

            if ($existente) {
                if ($existente->trashed()) {
                    $existente->restore();
                }

                // Solo completa si nadie lo declaro todavia.
                if ($existente->comportamiento === null) {
                    $existente->update(['comportamiento' => $rol['comportamiento']]);
                }

                continue;
            }

            RolLaboral::create([
                'nombre' => $rol['nombre'],
                'comportamiento' => $rol['comportamiento'],
            ]);
        }
    }

    private function completarRoles(): void
    {
        RolLaboral::query()
            ->whereNull('comportamiento')
            ->get()
            ->each(function (RolLaboral $rol) {
                $capacidad = $this->deducir((string) $rol->nombre, self::PISTAS_ROL);

                // Una persona sin pistas claras es apoyo: alguien que trabaja
                // sin maquina propia.
                $rol->update(['comportamiento' => $capacidad ?? CapacidadCuadrilla::APOYO->value]);
            });
    }

    private function completarMaquinarias(): void
    {
        TipoMaquinaria::query()
            ->whereNull('categoria')
            ->get()
            ->each(function (TipoMaquinaria $tipo) {
                $capacidad = $this->deducir((string) $tipo->nombre, self::PISTAS_MAQUINARIA);

                if ($capacidad !== null) {
                    $tipo->update(['categoria' => $capacidad]);
                }
            });
    }

    /**
     * @param  array<string, array<int, string>>  $pistas
     */
    private function deducir(string $nombre, array $pistas): ?string
    {
        $nombre = mb_strtolower($nombre);

        foreach ($pistas as $capacidad => $claves) {
            foreach ($claves as $clave) {
                if (str_contains($nombre, $clave)) {
                    return $capacidad;
                }
            }
        }

        return null;
    }
}
