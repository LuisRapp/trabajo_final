<?php

use App\Models\HistoricoCostosMaquinaria;
use App\Models\Maquinaria;
use App\Services\HistoricoCostosMaquinariaService;
use Illuminate\Validation\ValidationException;

it('crea un historico de costo de maquinaria', function () {
    $maquinaria = Maquinaria::factory()->create();

    $historico = (new HistoricoCostosMaquinariaService)->crearOActualizar(null, [
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'costo_por_tonelada' => 75,
        'fecha_inicio_vigencia' => '2026-01-01',
    ]);

    expect($historico->id_maquinaria)->toBe($maquinaria->id_maquinaria);
    expect((float) $historico->costo_por_tonelada)->toBe(75.0);
});

it('rechaza una vigencia que termina antes de empezar', function () {
    $maquinaria = Maquinaria::factory()->create();

    (new HistoricoCostosMaquinariaService)->crearOActualizar(null, [
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'costo_por_tonelada' => 75,
        'fecha_inicio_vigencia' => '2026-06-01',
        'fecha_fin_vigencia' => '2026-05-01',
    ]);
})->throws(ValidationException::class);

it('eliminar hace baja logica del historico de costos', function () {
    $historico = HistoricoCostosMaquinaria::create([
        'id_maquinaria' => Maquinaria::factory()->create()->id_maquinaria,
        'costo_por_tonelada' => 50,
        'fecha_inicio_vigencia' => '2026-01-01',
    ]);

    (new HistoricoCostosMaquinariaService)->eliminar($historico->id_costo);

    expect(HistoricoCostosMaquinaria::find($historico->id_costo))->toBeNull();
    expect(HistoricoCostosMaquinaria::withTrashed()->find($historico->id_costo)->trashed())->toBeTrue();
});
