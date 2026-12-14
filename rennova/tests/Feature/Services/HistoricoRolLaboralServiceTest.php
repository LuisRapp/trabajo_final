<?php

use App\Models\HistoricoRolLaboral;
use App\Models\RolLaboral;
use App\Services\HistoricoRolLaboralService;
use Illuminate\Validation\ValidationException;

it('crea un historico de rol con precio y jornal', function () {
    $rol = RolLaboral::factory()->create();

    $historico = (new HistoricoRolLaboralService)->crearOActualizar(null, [
        'rol_laboral_id' => $rol->id_rol_laboral,
        'precio_tonelada' => 120,
        'jornal_diario' => 1800,
        'fecha_inicio' => '2026-01-01',
        'motivo_cambio' => 'Ajuste anual',
    ]);

    expect($historico->rol_laboral_id)->toBe($rol->id_rol_laboral);
    expect((float) $historico->jornal_diario)->toBe(1800.0);
});

it('rechaza una fecha de fin anterior al inicio', function () {
    $rol = RolLaboral::factory()->create();

    (new HistoricoRolLaboralService)->crearOActualizar(null, [
        'rol_laboral_id' => $rol->id_rol_laboral,
        'fecha_inicio' => '2026-06-01',
        'fecha_fin' => '2026-05-01',
    ]);
})->throws(ValidationException::class);

it('eliminar hace baja logica del historico', function () {
    $historico = HistoricoRolLaboral::factory()->create();

    (new HistoricoRolLaboralService)->eliminar($historico->id);

    expect(HistoricoRolLaboral::find($historico->id))->toBeNull();
    expect(HistoricoRolLaboral::withTrashed()->find($historico->id)->trashed())->toBeTrue();
});
