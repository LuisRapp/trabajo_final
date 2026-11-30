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
                // Un rol sin pistas claras no se asume peon: queda como "otra"
                // hasta que alguien lo declare.
                $capacidad = CapacidadCuadrilla::inferirPersona((string) $rol->nombre)
                    ?? CapacidadCuadrilla::OTRA;

                $rol->update(['comportamiento' => $capacidad->value]);
            });
    }

    private function completarMaquinarias(): void
    {
        TipoMaquinaria::query()
            ->whereNull('categoria')
            ->get()
            ->each(function (TipoMaquinaria $tipo) {
                $capacidad = CapacidadCuadrilla::inferirMaquina((string) $tipo->nombre);

                if ($capacidad !== null) {
                    $tipo->update(['categoria' => $capacidad->value]);
                }
            });
    }
}
