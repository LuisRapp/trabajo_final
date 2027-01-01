<?php

use App\Models\Empleado;
use App\Models\Lote;
use App\Models\Usuario;
use App\Services\AsignacionLoteService;
use Illuminate\Database\QueryException;

/**
 * Lote activo con una cuadrilla de empleados asignados.
 */
function loteConCuadrilla(int $cantidad = 2): array
{
    $lote = Lote::factory()->activo()->create();
    $empleados = Empleado::factory()->count($cantidad)->create();
    $lote->empleados()->attach($empleados->pluck('id_empleado'));

    return [$lote, $empleados];
}

test('designarEncargado marca al empleado y deja uno solo por lote', function () {
    [$lote, $empleados] = loteConCuadrilla();
    $servicio = app(AsignacionLoteService::class);

    $servicio->designarEncargado($lote->id_lote, $empleados[0]->id_empleado);

    $encargado = $lote->empleados()->wherePivot('es_encargado', true)->sole();
    expect($encargado->id_empleado)->toBe($empleados[0]->id_empleado);

    $servicio->designarEncargado($lote->id_lote, $empleados[1]->id_empleado);

    $encargados = $lote->empleados()->wherePivot('es_encargado', true)->get();
    expect($encargados)->toHaveCount(1)
        ->and($encargados->first()->id_empleado)->toBe($empleados[1]->id_empleado);
});

test('designarEncargado rechaza un empleado fuera de la cuadrilla', function () {
    [$lote] = loteConCuadrilla();
    $ajeno = Empleado::factory()->create();

    expect(fn () => app(AsignacionLoteService::class)->designarEncargado($lote->id_lote, $ajeno->id_empleado))
        ->toThrow(RuntimeException::class);
});

test('designarEncargado con null limpia la marca', function () {
    [$lote, $empleados] = loteConCuadrilla();
    $servicio = app(AsignacionLoteService::class);

    $servicio->designarEncargado($lote->id_lote, $empleados[0]->id_empleado);
    $servicio->designarEncargado($lote->id_lote, null);

    expect($lote->empleados()->wherePivot('es_encargado', true)->count())->toBe(0);
});

test('desvincular al encargado limpia la marca', function () {
    [$lote, $empleados] = loteConCuadrilla();
    app(AsignacionLoteService::class)->designarEncargado($lote->id_lote, $empleados[0]->id_empleado);

    $lote->empleados()->detach($empleados[0]->id_empleado);

    expect($lote->empleados()->wherePivot('es_encargado', true)->count())->toBe(0);
});

test('el pivot de empleados expone es_encargado', function () {
    [$lote, $empleados] = loteConCuadrilla();
    app(AsignacionLoteService::class)->designarEncargado($lote->id_lote, $empleados[0]->id_empleado);

    $empleado = $lote->fresh()->empleados->firstWhere('id_empleado', $empleados[0]->id_empleado);

    expect((bool) $empleado->pivot->es_encargado)->toBeTrue();
});

test('usuarios.id_empleado es unico y admite varios null', function () {
    $empleado = Empleado::factory()->create();
    Usuario::factory()->create(['id_empleado' => $empleado->id_empleado]);
    Usuario::factory()->create(['id_empleado' => null]);
    Usuario::factory()->create(['id_empleado' => null]);

    expect(Usuario::query()->whereNull('id_empleado')->count())->toBe(2);

    expect(fn () => Usuario::factory()->create(['id_empleado' => $empleado->id_empleado]))
        ->toThrow(QueryException::class);
});
