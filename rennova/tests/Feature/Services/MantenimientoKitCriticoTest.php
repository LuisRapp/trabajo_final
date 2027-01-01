<?php

use App\Models\Insumo;
use App\Models\KitMantenimientoPreventivo;
use App\Models\Mantenimiento;
use App\Models\Maquinaria;
use App\Models\TipoMantenimiento;
use App\Services\InventarioService;
use App\Services\MantenimientoService;

/**
 * Orden preventiva en curso con kit de insumos obligatorios y stock.
 */
function ordenEnCursoConKitObligatorio(int $cantidadInsumos = 2): array
{
    $tipo = TipoMantenimiento::factory()->preventivo()->create();
    $maquinaria = Maquinaria::factory()->create();
    $mantenimiento = Mantenimiento::factory()->enCurso()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'id_tipo_mantenimiento' => $tipo->id_tipo_mantenimiento,
    ]);
    $insumos = Insumo::factory()->count($cantidadInsumos)->create();
    foreach ($insumos as $insumo) {
        KitMantenimientoPreventivo::factory()->paraMaquinaria($maquinaria)->create([
            'id_insumo' => $insumo->id_insumo,
            'cantidad_requerida' => 5,
            'es_obligatorio' => true,
        ]);
        InventarioService::registrarEntrada($insumo->id_insumo, 20, 50);
    }

    return [$mantenimiento, $insumos];
}

test('completar preventivo rechaza si falta un insumo obligatorio del kit', function () {
    [$mantenimiento, $insumos] = ordenEnCursoConKitObligatorio();

    $resultado = app(MantenimientoService::class)->completarMantenimiento(
        $mantenimiento->id_mantenimiento,
        [['id_insumo' => $insumos[0]->id_insumo, 'cantidad_utilizada' => 5]],
        100
    );

    expect($resultado['success'])->toBeFalse()
        ->and($resultado['message'])->toContain($insumos[1]->nombre)
        ->and($mantenimiento->fresh()->estado)->toBe('en curso')
        ->and((float) $insumos[0]->fresh()->stock)->toBe(20.0);
});

test('completar preventivo rechaza cantidad cero en un obligatorio del kit', function () {
    [$mantenimiento, $insumos] = ordenEnCursoConKitObligatorio();

    $resultado = app(MantenimientoService::class)->completarMantenimiento(
        $mantenimiento->id_mantenimiento,
        [
            ['id_insumo' => $insumos[0]->id_insumo, 'cantidad_utilizada' => 5],
            ['id_insumo' => $insumos[1]->id_insumo, 'cantidad_utilizada' => 0],
        ],
        100
    );

    expect($resultado['success'])->toBeFalse()
        ->and($mantenimiento->fresh()->estado)->toBe('en curso');
});

test('completar preventivo acepta con todo el kit obligatorio cargado', function () {
    [$mantenimiento, $insumos] = ordenEnCursoConKitObligatorio();

    $resultado = app(MantenimientoService::class)->completarMantenimiento(
        $mantenimiento->id_mantenimiento,
        $insumos->map(fn ($i) => ['id_insumo' => $i->id_insumo, 'cantidad_utilizada' => 5])->all(),
        100
    );

    expect($resultado['success'])->toBeTrue()
        ->and($mantenimiento->fresh()->estado)->toBe('completado');
});

test('completar correctivo no exige el kit obligatorio', function () {
    $tipo = TipoMantenimiento::factory()->correctivo()->create();
    $maquinaria = Maquinaria::factory()->create();
    $mantenimiento = Mantenimiento::factory()->enCurso()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'id_tipo_mantenimiento' => $tipo->id_tipo_mantenimiento,
    ]);
    $insumo = Insumo::factory()->create();
    KitMantenimientoPreventivo::factory()->paraMaquinaria($maquinaria)->create([
        'id_insumo' => $insumo->id_insumo,
        'cantidad_requerida' => 5,
        'es_obligatorio' => true,
    ]);

    $resultado = app(MantenimientoService::class)->completarMantenimiento($mantenimiento->id_mantenimiento, [], 100);

    expect($resultado['success'])->toBeTrue();
});
