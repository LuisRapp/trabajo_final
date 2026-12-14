<?php

use App\Models\Carga;
use App\Models\Empleado;
use App\Models\ParteDiario;
use App\Models\Recibo;
use App\Services\ReciboService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

it('calcula el monto neto como bruto menos descuentos', function () {
    $empleado = Empleado::factory()->create();

    $recibo = (new ReciboService)->crearOActualizar(null, [
        'id_empleado' => $empleado->id_empleado,
        'fecha_emision' => '2026-12-01',
        'monto_bruto' => 1000,
        'descuentos' => 250,
        'observaciones' => 'Liquidacion de prueba',
    ]);

    expect((float) $recibo->monto)->toBe(750.0);
});

it('rechaza descuentos mayores al monto bruto', function () {
    $empleado = Empleado::factory()->create();

    (new ReciboService)->crearOActualizar(null, [
        'id_empleado' => $empleado->id_empleado,
        'fecha_emision' => '2026-12-01',
        'monto_bruto' => 1000,
        'descuentos' => 1500,
    ]);
})->throws(ValidationException::class);

it('eliminar libera las cargas y jornales imputados y hace baja logica', function () {
    $recibo = Recibo::factory()->create();
    $empleado = $recibo->empleado;

    $carga = Carga::factory()->create();
    $parte = ParteDiario::factory()->create();

    DB::table('carga_empleado')->insert([
        'id_carga' => $carga->id_carga,
        'id_empleado' => $empleado->id_empleado,
        'id_recibo' => $recibo->id_recibo,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('parte_diario_empleado')->insert([
        'id_parte_diario' => $parte->id_parte_diario,
        'id_empleado' => $empleado->id_empleado,
        'id_recibo' => $recibo->id_recibo,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    (new ReciboService)->eliminar($recibo->id_recibo);

    expect(DB::table('carga_empleado')->where('id_carga', $carga->id_carga)->value('id_recibo'))->toBeNull();
    expect(DB::table('parte_diario_empleado')->where('id_parte_diario', $parte->id_parte_diario)->value('id_recibo'))->toBeNull();
    expect(Recibo::find($recibo->id_recibo))->toBeNull();
    expect(Recibo::withTrashed()->find($recibo->id_recibo)->trashed())->toBeTrue();
});
