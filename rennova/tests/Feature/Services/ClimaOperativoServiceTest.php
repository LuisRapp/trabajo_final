<?php

use App\Models\ClimaDiaLote;
use App\Models\Lote;
use App\Services\ClimaDecisionService;
use App\Services\ClimaOperativoService;

it('devuelve el registro existente de un dia pasado sin consultar la API', function () {
    $lote = Lote::factory()->create();
    $ayer = now()->subDay()->toDateString();

    ClimaDiaLote::create([
        'id_lote' => $lote->id_lote,
        'fecha' => $ayer,
        'estado_operativo' => 'NO_OPERATIVO',
        'razon' => 'Lluvia',
        'fuente' => 'api',
    ]);

    $registro = (new ClimaOperativoService)->obtenerEstadoDia($lote, $ayer);

    expect($registro->estado_operativo)->toBe('NO_OPERATIVO');
    expect($registro->fuente)->toBe('api');
});

it('crea un fallback operativo cuando no hay pronostico', function () {
    $lote = Lote::factory()->create();

    $this->mock(ClimaDecisionService::class, function ($mock) {
        $mock->shouldReceive('sincronizarPronostico')
            ->once()
            ->andReturn(['success' => false, 'error' => 'sin api']);
    });

    $registro = (new ClimaOperativoService)->obtenerEstadoDia($lote, now()->toDateString());

    expect($registro->estado_operativo)->toBe('OPERATIVO');
    expect($registro->fuente)->toBe('fallback');
    expect($registro->api_error)->toBe('sin api');

    $this->assertDatabaseHas('clima_dias_lote', [
        'id_lote' => $lote->id_lote,
        'fuente' => 'fallback',
    ]);
});
