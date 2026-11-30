<?php

use App\Enums\TaskType;
use App\Models\Lote;
use App\Models\LoteTarea;
use App\Models\PropuestaAsignacion;

test('el comando regenera propuestas de lotes activos con tareas planificadas', function () {
    $activo = Lote::factory()->create(['estado' => 'activo', 'main_task_type' => TaskType::TALA_RASA->value]);
    LoteTarea::factory()->create([
        'id_lote' => $activo->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
        'superficie_afectada_ha' => 10,
    ]);

    $cerrado = Lote::factory()->create(['estado' => 'cerrado']);
    LoteTarea::factory()->create([
        'id_lote' => $cerrado->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
    ]);

    // Propuesta vieja del lote activo: el comando la cierra y genera una nueva.
    $vieja = PropuestaAsignacion::factory()->for($activo, 'lote')->create(['status' => 'draft']);

    $this->artisan('propuestas:regenerar')->assertSuccessful();

    expect($vieja->refresh()->status)->toBe('closed')
        ->and(PropuestaAsignacion::where('id_lote', $activo->id_lote)->where('status', 'draft')->exists())->toBeTrue()
        ->and(PropuestaAsignacion::where('id_lote', $cerrado->id_lote)->exists())->toBeFalse();
});

test('el comando se puede limitar a un lote', function () {
    $uno = Lote::factory()->create(['estado' => 'activo', 'main_task_type' => TaskType::TALA_RASA->value]);
    $dos = Lote::factory()->create(['estado' => 'activo', 'main_task_type' => TaskType::TALA_RASA->value]);

    foreach ([$uno, $dos] as $lote) {
        LoteTarea::factory()->create([
            'id_lote' => $lote->id_lote,
            'tipo_tarea' => TaskType::TALA_RASA->value,
            'estado' => 'planificada',
            'superficie_afectada_ha' => 5,
        ]);
    }

    $this->artisan('propuestas:regenerar', ['--lote' => $uno->id_lote])->assertSuccessful();

    expect(PropuestaAsignacion::where('id_lote', $uno->id_lote)->exists())->toBeTrue()
        ->and(PropuestaAsignacion::where('id_lote', $dos->id_lote)->exists())->toBeFalse();
});
