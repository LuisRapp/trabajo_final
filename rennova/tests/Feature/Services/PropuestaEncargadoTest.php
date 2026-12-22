<?php

use App\Models\Empleado;
use App\Models\Lote;
use App\Models\PropuestaAsignacion;
use App\Models\PropuestaAsignacionEmpleado;
use App\Services\AsignacionLoteService;
use App\Services\PropuestaAsignacionService;

test('confirmar con encargadoId persiste el encargado en el lote', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $empleado = Empleado::factory()->create();
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);

    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $resultado = PropuestaAsignacionService::confirmar($propuesta->id_allocation_proposal, $empleado->id_empleado);

    expect($resultado['error'])->toBeNull();

    $encargado = $lote->fresh()->empleados()->wherePivot('es_encargado', true)->sole();
    expect($encargado->id_empleado)->toBe($empleado->id_empleado);
});

test('confirmar sin encargadoId no cambia el encargado del lote', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $empleado = Empleado::factory()->create();
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);

    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    // Vincular el empleado al lote antes de designarlo encargado
    $lote->empleados()->attach($empleado->id_empleado);

    // Primero designamos un encargado directamente
    app(AsignacionLoteService::class)->designarEncargado($lote->id_lote, $empleado->id_empleado);

    // Luego confirmamos sin pasar encargadoId: no debe cambiar el encargado
    $resultado = PropuestaAsignacionService::confirmar($propuesta->id_allocation_proposal);

    expect($resultado['error'])->toBeNull();
    expect($lote->fresh()->empleados()->wherePivot('es_encargado', true)->sole()->id_empleado)
        ->toBe($empleado->id_empleado);
});
