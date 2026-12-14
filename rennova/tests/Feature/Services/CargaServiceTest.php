<?php

use App\Models\Cliente;
use App\Models\Lote;
use App\Services\CargaService;
use Illuminate\Validation\ValidationException;

it('lista solo lotes en proceso, mas el lote que se esta editando', function () {
    $enProceso = Lote::factory()->enProceso()->create();
    $activo = Lote::factory()->activo()->create();
    $cerrado = Lote::factory()->cerrado()->create();

    $servicio = new CargaService;

    $ids = $servicio->listarLotes()->pluck('id_lote')->all();
    expect($ids)->toContain($enProceso->id_lote)
        ->not->toContain($activo->id_lote)
        ->not->toContain($cerrado->id_lote);

    $idsConIncluido = $servicio->listarLotes($activo->id_lote)->pluck('id_lote')->all();
    expect($idsConIncluido)->toContain($activo->id_lote);
});

it('rechaza una carga con fecha futura', function () {
    $lote = Lote::factory()->create();
    $cliente = Cliente::factory()->create();

    (new CargaService)->crearOActualizar(null, [
        'id_lote' => $lote->id_lote,
        'id_cliente' => $cliente->id_cliente,
        'fecha_carga' => now()->addDay()->toDateString(),
    ]);
})->throws(ValidationException::class);

it('exige cliente para registrar una carga', function () {
    $lote = Lote::factory()->create();

    (new CargaService)->crearOActualizar(null, [
        'id_lote' => $lote->id_lote,
        'fecha_carga' => now()->toDateString(),
    ]);
})->throws(ValidationException::class);

it('crea una carga valida', function () {
    $lote = Lote::factory()->create();
    $cliente = Cliente::factory()->create();

    $carga = (new CargaService)->crearOActualizar(null, [
        'id_lote' => $lote->id_lote,
        'id_cliente' => $cliente->id_cliente,
        'fecha_carga' => now()->toDateString(),
        'peso_neto' => 15000,
    ]);

    expect($carga->id_cliente)->toBe($cliente->id_cliente);
    $this->assertDatabaseHas('cargas', ['id_carga' => $carga->id_carga, 'peso_neto' => 15000]);
});
