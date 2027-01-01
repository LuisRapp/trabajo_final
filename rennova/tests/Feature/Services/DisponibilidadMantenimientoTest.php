<?php

use App\Models\Lote;
use App\Models\Mantenimiento;
use App\Models\Maquinaria;
use App\Services\AsignacionDisponibilidadService;

test('una maquina con orden abierta no esta libre para propuestas nuevas', function (string $estado) {
    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    Mantenimiento::factory()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'estado' => $estado,
    ]);

    expect(app(AsignacionDisponibilidadService::class)->maquinariasOcupadasIds())
        ->toContain($maquinaria->id_maquinaria);
})->with(['programado', 'en curso', 'vencido']);

test('una maquina con orden completado sigue libre', function () {
    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    Mantenimiento::factory()->completado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
    ]);

    expect(app(AsignacionDisponibilidadService::class)->maquinariasOcupadasIds())
        ->not->toContain($maquinaria->id_maquinaria);
});

test('la maquina ya asignada a un lote activo sigue ocupada por el lote', function () {
    $lote = Lote::factory()->activo()->create();
    $maquinaria = Maquinaria::factory()->create(['estado' => 'asignada']);
    $lote->maquinarias()->attach($maquinaria->id_maquinaria);

    expect(app(AsignacionDisponibilidadService::class)->maquinariasOcupadasIds())
        ->toContain($maquinaria->id_maquinaria);
});
