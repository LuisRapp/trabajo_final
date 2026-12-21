<?php

use App\Models\ClimaDiaLote;
use App\Models\Lote;
use App\Services\ClimaAnalisisService;
use Carbon\Carbon;

it('mide la tasa de acierto normalizando a trabajable vs no trabajable', function () {
    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    $semanales = diasLaboralesRecientes(3);

    ClimaDiaLote::create([
        'id_lote' => $lote->id_lote,
        'fecha' => $semanales[0],
        'estado_operativo' => 'OPERATIVO',
        'estado_pronostico' => 'OPERATIVO',
        'estado_real' => 'OPERATIVO',
    ]);

    ClimaDiaLote::create([
        'id_lote' => $lote->id_lote,
        'fecha' => $semanales[1],
        'estado_operativo' => 'INACTIVO',
        'estado_pronostico' => 'INACTIVO',
        'estado_real' => 'INACTIVO',
    ]);

    ClimaDiaLote::create([
        'id_lote' => $lote->id_lote,
        'fecha' => $semanales[2],
        'estado_operativo' => 'INACTIVO',
        'estado_pronostico' => 'OPERATIVO',
        'estado_real' => 'INACTIVO',
    ]);

    $resultado = app(ClimaAnalisisService::class)->tasaAcierto($lote);

    expect($resultado['total'])->toBe(3)
        ->and($resultado['aciertos'])->toBe(2)
        ->and($resultado['porcentaje'])->toBe(67);
});

it('trata operativo condicional como trabajable', function () {
    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    ClimaDiaLote::create([
        'id_lote' => $lote->id_lote,
        'fecha' => diasLaboralesRecientes(1)[0],
        'estado_operativo' => 'OPERATIVO',
        'estado_pronostico' => 'OPERATIVO_CONDICIONAL',
        'estado_real' => 'OPERATIVO',
    ]);

    $resultado = app(ClimaAnalisisService::class)->tasaAcierto($lote);

    expect($resultado['aciertos'])->toBe(1)
        ->and($resultado['total'])->toBe(1);
});

it('excluye los fines de semana del calculo', function () {
    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    $sabado = now()->next(Carbon::SATURDAY);

    ClimaDiaLote::create([
        'id_lote' => $lote->id_lote,
        'fecha' => $sabado->toDateString(),
        'estado_operativo' => 'OPERATIVO',
        'estado_pronostico' => 'INACTIVO', // no laboral
        'estado_real' => 'OPERATIVO',     // real operativo: no es fallo del pronostico
    ]);

    $resultado = app(ClimaAnalisisService::class)->tasaAcierto($lote);

    expect($resultado['total'])->toBe(0)
        ->and($resultado['porcentaje'])->toBeNull();
});

it('devuelve porcentaje nulo sin muestra', function () {
    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    expect(app(ClimaAnalisisService::class)->tasaAcierto($lote))->toBe([
        'aciertos' => 0,
        'total' => 0,
        'porcentaje' => null,
    ]);
});

function diasLaboralesRecientes(int $cantidad): array
{
    $dias = [];
    $offset = 1;

    while (count($dias) < $cantidad) {
        $fecha = now()->subDays($offset);
        if (! $fecha->isWeekend()) {
            $dias[] = $fecha->toDateString();
        }
        $offset++;
    }

    return $dias;
}
