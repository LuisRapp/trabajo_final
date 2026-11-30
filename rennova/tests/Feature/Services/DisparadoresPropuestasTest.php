<?php

use App\Http\Livewire\LotePlanificacionTareas;
use App\Jobs\GenerateAllocationProposalsForLote;
use App\Models\Lote;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

// S1: un solo disparador. El observador de Lote encolaba propuestas al crear el
// lote o cambiar su estado/especie/superficie/tarea principal; ese camino se
// elimino porque la planificacion de tareas es el momento en que existen las
// tareas sobre las que se propone.

test('crear un lote no encola propuestas de asignacion', function () {
    Queue::fake();

    Lote::factory()->create(['estado' => 'activo']);

    Queue::assertNotPushed(GenerateAllocationProposalsForLote::class);
});

test('cambiar el estado del lote no encola propuestas de asignacion', function () {
    Queue::fake();

    $lote = Lote::factory()->create(['estado' => 'activo']);

    $lote->update(['estado' => 'en_proceso']);

    Queue::assertNotPushed(GenerateAllocationProposalsForLote::class);
});

test('guardar la planificacion de tareas encola las propuestas', function () {
    Queue::fake();

    $usuario = usuarioConPermisos(['ver-lotes', 'editar-lotes']);
    $lote = Lote::factory()->create([
        'estado' => 'activo',
        'superficie' => 30,
    ]);

    Livewire::actingAs($usuario)
        ->test(LotePlanificacionTareas::class, ['loteId' => $lote->id_lote])
        ->set('tareas', [[
            'tipo_tarea' => \App\Enums\TaskType::RALEO->value,
            'superficie_afectada_ha' => 10,
            'observaciones' => null,
        ]])
        ->call('guardar');

    Queue::assertPushed(GenerateAllocationProposalsForLote::class);
});
