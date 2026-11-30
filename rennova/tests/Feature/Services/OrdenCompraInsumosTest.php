<?php

use App\Models\Insumo;
use App\Models\Lote;
use App\Models\PropuestaAsignacion;
use App\Models\PropuestaAsignacionInsumo;
use App\Models\UnidadMedida;
use App\Models\Usuario;
use App\Notifications\OrdenCompraPropuestaNotification;

test('la orden de compra muestra la cantidad de cada insumo', function () {
    $lote = Lote::factory()->create();
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create();

    $unidad = UnidadMedida::factory()->create(['nombre' => 'litros']);
    $insumo = Insumo::factory()->create(['nombre' => 'Aceite de cadena', 'id_unidad_medida' => $unidad->id_unidad_medida]);

    PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => 12.5,
        'stock_disponible' => 5,
        'cantidad_a_comprar' => 7.5,
        'costo_estimado_semana_1' => 250,
        'selected' => true,
    ]);

    $propuesta->load([
        'proposedInsumos.insumo.unidadMedida',
        'proposedEmployees.empleado.rolLaboral',
        'proposedMaquinarias.maquinaria.tipoMaquinaria',
    ]);

    $mail = (new OrdenCompraPropuestaNotification($propuesta))->toMail(new Usuario);
    $lineas = implode("\n", array_map(fn ($l) => is_string($l) ? $l : '', $mail->introLines));

    expect($lineas)->toContain('Aceite de cadena')
        ->and($lineas)->toContain('necesita 12.5')
        ->and($lineas)->toContain('en stock: 5')
        ->and($lineas)->toContain('a comprar: 7.5')
        ->and($lineas)->toContain('primera semana');
});

test('la orden de compra avisa cuando el stock cubre la semana', function () {
    $lote = Lote::factory()->create();
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create();
    $insumo = Insumo::factory()->create(['nombre' => 'Aceite negro']);

    PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => 10,
        'stock_disponible' => 25,
        'cantidad_a_comprar' => 0,
        'costo_estimado_semana_1' => 0,
        'selected' => true,
    ]);

    $propuesta->load(['proposedInsumos.insumo.unidadMedida']);

    $mail = (new OrdenCompraPropuestaNotification($propuesta))->toMail(new Usuario);
    $lineas = implode("\n", array_map(fn ($l) => is_string($l) ? $l : '', $mail->introLines));

    expect($lineas)->toContain('retirar, no comprar');
});

test('la orden de compra avisa cuando un insumo no tiene consumo historico', function () {
    $lote = Lote::factory()->create();
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create();
    $insumo = Insumo::factory()->create(['nombre' => 'Lima']);

    PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => null,
        'costo_estimado_semana_1' => null,
        'selected' => true,
    ]);

    $propuesta->load(['proposedInsumos.insumo.unidadMedida']);

    $mail = (new OrdenCompraPropuestaNotification($propuesta))->toMail(new Usuario);
    $lineas = implode("\n", array_map(fn ($l) => is_string($l) ? $l : '', $mail->introLines));

    expect($lineas)->toContain('sin consumo histórico');
});
