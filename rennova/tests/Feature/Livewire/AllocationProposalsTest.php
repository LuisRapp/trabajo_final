<?php

use App\Enums\TaskType;
use App\Http\Livewire\AllocationProposals;
use App\Models\Empleado;
use App\Models\Lote;
use App\Models\LoteTarea;
use App\Models\Maquinaria;
use App\Models\PropuestaAsignacion;
use App\Models\PropuestaAsignacionEmpleado;
use App\Models\PropuestaAsignacionMaquinaria;
use App\Services\AutomaticAllocationService;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();

    $this->usuario = usuarioConPermisos(['crear-propuestas-asignacion', 'editar-propuestas-asignacion']);
});

test('la ruta de propuestas con lote abre las sugerencias acotadas a ese lote', function () {
    $lote = Lote::factory()->activo()->create();
    $usuario = usuarioConPermisos(['ver-propuestas-asignacion']);

    $this->actingAs($usuario)
        ->get(route('propuestas-asignacion.index', ['lote' => $lote->id_lote]))
        ->assertOk()
        ->assertSee('Sugerencias de asignación')
        ->assertSee('Lote #'.$lote->id_lote);
});

// =========================================================================
// generarAhora()
// =========================================================================

test('generarAhora genera propuestas para un lote con tareas planificadas', function () {
    $this->mock(AutomaticAllocationService::class)
        ->shouldIgnoreMissing()
        ->shouldReceive('proposeForLoteTarea')
        ->once()
        ->andReturnUsing(function (LoteTarea $tarea) {
            return PropuestaAsignacion::factory()->for($tarea->lote()->first(), 'lote')->create([
                'id_lote_tarea' => $tarea->id_lote_tarea,
                'tipo_tarea' => $tarea->tipo_tarea,
                'status' => 'draft',
            ]);
        });

    $lote = Lote::factory()->create([
        'estado' => 'activo',
        'main_task_type' => TaskType::TALA_RASA->value,
    ]);
    $tarea = LoteTarea::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
    ]);

    $componente = Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('generarAhora');

    $propuesta = PropuestaAsignacion::query()
        ->where('id_lote', $lote->id_lote)
        ->where('status', 'draft')
        ->first();

    $componente
        ->assertSee('Propuestas generadas correctamente.')
        ->assertSet('selected_proposal_id', $propuesta->id_allocation_proposal);

    expect($propuesta)->not->toBeNull()
        ->and($propuesta->status)->toBe('draft')
        ->and($propuesta->id_lote_tarea)->toBe($tarea->id_lote_tarea);
});

test('generarAhora sin lote seleccionado muestra error', function () {
    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class)
        ->call('generarAhora')
        ->assertSee('Seleccione un lote para generar propuestas.');
});

test('generarAhora con lote inactivo muestra error', function () {
    $loteInactivo = Lote::factory()->inactivo()->create();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $loteInactivo->id_lote])
        ->call('generarAhora')
        ->assertSee('El lote está inactivo. Activá el lote para generar propuestas de asignación.');
});

// =========================================================================
// guardarSeleccion()
// =========================================================================

test('guardarSeleccion persiste los flags selected', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);

    $emp1 = PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'selected' => true,
    ]);
    $emp2 = PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'selected' => true,
    ]);
    $maq = PropuestaAsignacionMaquinaria::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'selected' => true,
    ]);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->set('employeeSelected.'.$emp2->id_allocation_proposal_employee, false)
        ->set('maquinariaSelected.'.$maq->id_allocation_proposal_maquinaria, false)
        ->call('guardarSeleccion')
        ->assertSee('Selección guardada correctamente.');

    expect($emp1->refresh()->selected)->toBeTrue()
        ->and($emp2->refresh()->selected)->toBeFalse()
        ->and($maq->refresh()->selected)->toBeFalse();
});

// =========================================================================
// confirmar() — confianza normal
// =========================================================================

test('confirmar aplica la propuesta de confianza normal y sincroniza el lote', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);
    $empleado = Empleado::factory()->create();
    $maquinaria = Maquinaria::factory()->create();

    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);
    PropuestaAsignacionMaquinaria::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'selected' => true,
    ]);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar')
        ->assertRedirect(route('lotes.ficha', ['loteId' => $lote->id_lote]));

    expect($propuesta->refresh()->status)->toBe('applied');
    expect($lote->refresh()->estado)->toBe('en_proceso');

    $this->assertDatabaseHas('lote_empleado', [
        'id_lote' => $lote->id_lote,
        'id_empleado' => $empleado->id_empleado,
    ]);
    $this->assertDatabaseHas('lote_maquinaria', [
        'id_lote' => $lote->id_lote,
        'id_maquinaria' => $maquinaria->id_maquinaria,
    ]);
});

// =========================================================================
// confirmar() — baja confianza
// =========================================================================

test('una propuesta de baja confianza se aplica en un solo paso y queda marcada', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->lowConfidence()->for($lote, 'lote')->create(['status' => 'draft']);
    $empleado = Empleado::factory()->create();
    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar')
        ->assertRedirect(route('lotes.ficha', ['loteId' => $lote->id_lote]));

    $propuesta->refresh();

    expect($propuesta->status)->toBe('applied')
        ->and($propuesta->meta['review_required'])->toBeTrue();
});

// =========================================================================
// confirmar() — conflictos
// =========================================================================

test('confirmar con empleado ocupado en otro lote en proceso da error y no aplica', function () {
    $loteActual = Lote::factory()->create(['estado' => 'activo']);
    $loteOcupado = Lote::factory()->enProceso()->create();
    $empleado = Empleado::factory()->create();
    $loteOcupado->empleados()->attach($empleado->id_empleado);

    $propuesta = PropuestaAsignacion::factory()->for($loteActual, 'lote')->create(['status' => 'draft']);
    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $loteActual->id_lote])
        ->call('confirmar')
        ->assertSee('No se pudo aplicar la propuesta. Intente nuevamente o contacte al administrador.');

    expect($propuesta->refresh()->status)->not->toBe('applied');
    expect($loteActual->refresh()->estado)->not->toBe('en_proceso');

    $this->assertDatabaseMissing('lote_empleado', [
        'id_lote' => $loteActual->id_lote,
        'id_empleado' => $empleado->id_empleado,
    ]);
});

test('confirmar con maquinaria ocupada en otro lote en proceso da error y no aplica', function () {
    $loteActual = Lote::factory()->create(['estado' => 'activo']);
    $loteOcupado = Lote::factory()->enProceso()->create();
    $maquinaria = Maquinaria::factory()->create();
    $loteOcupado->maquinarias()->attach($maquinaria->id_maquinaria);

    $propuesta = PropuestaAsignacion::factory()->for($loteActual, 'lote')->create(['status' => 'draft']);
    PropuestaAsignacionMaquinaria::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'selected' => true,
    ]);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $loteActual->id_lote])
        ->call('confirmar')
        ->assertSee('No se pudo aplicar la propuesta. Intente nuevamente o contacte al administrador.');

    expect($propuesta->refresh()->status)->not->toBe('applied');
    expect($loteActual->refresh()->estado)->not->toBe('en_proceso');

    $this->assertDatabaseMissing('lote_maquinaria', [
        'id_lote' => $loteActual->id_lote,
        'id_maquinaria' => $maquinaria->id_maquinaria,
    ]);
});

// =========================================================================
// confirmar() — cierre de propuestas competidoras
// =========================================================================

test('confirmar cierra otras propuestas competidoras del mismo lote', function () {
    $lote = Lote::factory()->create([
        'estado' => 'activo',
        'main_task_type' => TaskType::TALA_RASA->value,
    ]);
    $propuesta1 = PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'status' => 'draft',
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'id_lote_tarea' => null,
    ]);
    $propuesta2 = PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'status' => 'draft',
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'id_lote_tarea' => null,
    ]);
    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta2->id_allocation_proposal,
        'selected' => true,
    ]);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar')
        ->assertRedirect(route('lotes.ficha', ['loteId' => $lote->id_lote]));

    expect($propuesta1->refresh()->status)->toBe('closed')
        ->and($propuesta2->refresh()->status)->toBe('applied');
});

test('confirmar no cierra propuestas de otros lotes', function () {
    $lote1 = Lote::factory()->create(['estado' => 'activo']);
    $lote2 = Lote::factory()->create(['estado' => 'activo']);
    $propuesta1 = PropuestaAsignacion::factory()->for($lote1, 'lote')->create(['status' => 'draft']);
    $propuesta2 = PropuestaAsignacion::factory()->for($lote2, 'lote')->create(['status' => 'draft']);
    $empleado = Empleado::factory()->create();
    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta1->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote1->id_lote])
        ->call('confirmar');

    expect($propuesta1->refresh()->status)->toBe('applied')
        ->and($propuesta2->refresh()->status)->toBe('draft');
});

// =========================================================================
// confirmar() — idempotencia
// =========================================================================

test('confirmar es idempotente sobre una propuesta ya aplicada', function () {
    $lote = Lote::factory()->enProceso()->create();
    $propuesta = PropuestaAsignacion::factory()->applied()->for($lote, 'lote')->create();

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar');

    expect($propuesta->refresh()->status)->toBe('applied');
    expect($lote->refresh()->estado)->toBe('en_proceso');
});

test('generarAhora con lote en proceso muestra error', function () {
    // Un lote en proceso ya tiene recursos asignados: generar otra propuesta
    // automatica solo confunde y, si se aplica, reemplaza lo que ya esta.
    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    $lote = Lote::factory()->create(['estado' => 'en_proceso']);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('generarAhora')
        ->assertSee('El lote está en proceso');
});

test('generarAhora deja seleccionada la propuesta mas nueva', function () {
    // Regresion: al generar se cierran los borradores previos, pero la seleccion
    // seguia apuntando a la vieja: la pantalla mostraba datos obsoletos y parecia
    // que la generacion no habia encontrado recursos.
    $lote = Lote::factory()->create([
        'estado' => 'activo',
        'main_task_type' => TaskType::TALA_RASA->value,
    ]);
    $tarea = LoteTarea::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
    ]);

    $vieja = PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'id_lote_tarea' => $tarea->id_lote_tarea,
        'tipo_tarea' => $tarea->tipo_tarea,
        'status' => 'draft',
    ]);

    $nueva = null;
    $this->mock(AutomaticAllocationService::class)
        ->shouldIgnoreMissing()
        ->shouldReceive('proposeForLoteTarea')
        ->once()
        ->andReturnUsing(function () use ($lote, $tarea, &$nueva) {
            $nueva = PropuestaAsignacion::factory()->for($lote, 'lote')->create([
                'id_lote_tarea' => $tarea->id_lote_tarea,
                'tipo_tarea' => $tarea->tipo_tarea,
                'status' => 'draft',
            ]);

            return $nueva;
        });

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSet('selected_proposal_id', $vieja->id_allocation_proposal)
        ->call('generarAhora')
        ->assertSet('selected_proposal_id', $nueva->id_allocation_proposal);
});

test('el detalle tiene una sola accion final para confirmar y aplicar', function () {
    // "Confirmar" y "Aplicar al lote" ejecutaban exactamente lo mismo: se unifican
    // en un boton para que no haya dos caminos con el mismo efecto.
    $lote = Lote::factory()->create(['estado' => 'activo']);
    PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSee('Confirmar y aplicar al lote')
        ->assertDontSee('Aplicar al lote');
});

test('al entrar por un lote se muestra la sugerencia vigente y no el historial', function () {
    // Desde el boton de la tabla de lotes no tiene sentido ver el historial de
    // propuestas: se entra a ver las sugerencias actuales de ese lote.
    $lote = Lote::factory()->create(['estado' => 'activo']);

    PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'closed']);
    $vigente = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSet('mostrar_listado', false)
        ->assertSet('selected_proposal_id', $vigente->id_allocation_proposal)
        ->assertDontSee('Guardar selección')
        ->assertDontSee('Detalle / Confirmar');
});

test('la generacion no propone recursos dados de baja', function () {
    // Una maquina retirada o un empleado que ya no esta no puede aparecer en una
    // sugerencia: el fallback de candidatos no filtraba el soft delete.
    $lote = Lote::factory()->create([
        'estado' => 'activo',
        'main_task_type' => TaskType::TALA_RASA->value,
    ]);
    LoteTarea::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
    ]);

    $empleado = Empleado::factory()->create();
    $maquinaria = Maquinaria::factory()->create();
    $empleado->delete();
    $maquinaria->delete();

    $resultado = \App\Services\PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta)->not->toBeNull()
        ->and($propuesta->proposedMaquinarias->pluck('id_maquinaria')->all())->not->toContain($maquinaria->id_maquinaria)
        ->and($propuesta->proposedEmployees->pluck('id_empleado')->all())->not->toContain($empleado->id_empleado);
});

test('sin destinatarios configurados la orden de compra no inventa una direccion', function () {
    // S4: la config caia a admin@example.com. Sin destinatarios reales no se
    // manda nada: la propuesta se aplica igual y el aviso queda sin enviar.
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);
    $empleado = Empleado::factory()->create(['email' => null]);

    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    config(['mail.purchase_order_emails' => [], 'mail.admin_email' => null]);
    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar');

    Notification::assertNothingSent();
});

test('confirmar deja intacta una propuesta ya aplicada al aplicar una competidora', function () {
    // S2: applied es terminal. Antes, cerrarPropuestasCompetidoras incluia
    // 'applied' y dejaba applied_at huerfano: no se sabia cual propuesta habia
    // generado las asignaciones del lote.
    $lote = Lote::factory()->create([
        'estado' => 'activo',
        'main_task_type' => TaskType::TALA_RASA->value,
    ]);

    $aplicada = PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'status' => 'applied',
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'id_lote_tarea' => null,
        'applied_at' => now(),
    ]);

    $competidora = PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'status' => 'draft',
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'id_lote_tarea' => null,
    ]);

    $empleado = Empleado::factory()->create();
    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $competidora->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar');

    expect($aplicada->refresh()->status)->toBe('applied')
        ->and($aplicada->applied_at)->not->toBeNull()
        ->and($competidora->refresh()->status)->toBe('applied');
});

test('liberar los recursos del lote no borra el estado aplicado de la propuesta', function () {
    // S2: el guardado manual del lote cerraba todas las propuestas, incluidas
    // las aplicadas.
    $lote = Lote::factory()->enProceso()->create();
    $propuesta = PropuestaAsignacion::factory()->applied()->for($lote, 'lote')->create();
    $empleado = Empleado::factory()->create();
    $lote->empleados()->attach($empleado->id_empleado);

    app(\App\Services\AsignacionLoteService::class)->liberarRecursos($lote->id_lote, [
        'user_id' => $this->usuario->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'pest',
        'url' => '/test',
    ]);

    expect($propuesta->refresh()->status)->toBe('applied')
        ->and($propuesta->applied_at)->not->toBeNull();
});

test('reconfirmar una propuesta aplicada informa que ya estaba aplicada', function () {
    // S2: antes retornaba sin decir nada y la UI reportaba exito falso.
    $lote = Lote::factory()->enProceso()->create();
    $propuesta = PropuestaAsignacion::factory()->applied()->for($lote, 'lote')->create();

    $resultado = \App\Services\PropuestaAsignacionService::confirmar($propuesta->id_allocation_proposal);

    expect($resultado['error'])->toBeNull()
        ->and($resultado['message'])->toContain('ya fue aplicada');
});

test('un fallo al enviar la orden de compra no convierte el confirmar en error', function () {
    // S3: el envio de la orden de compra corria dentro del try de confirmar.
    // Si el SMTP fallaba, la propuesta ya estaba aplicada pero el usuario veia
    // "No se pudo aplicar" y reintentaba.
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);
    $empleado = Empleado::factory()->create();

    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $this->app->bind(\App\Services\PropuestaAsignacionService::class, fn () => new class extends \App\Services\PropuestaAsignacionService
    {
        public function enviarOrdenCompraSiCorresponde(int $proposalId): void
        {
            throw new \RuntimeException('smtp caido');
        }
    });

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar')
        ->assertRedirect(route('lotes.ficha', ['loteId' => $lote->id_lote]))
        ->assertDontSee('No se pudo aplicar la propuesta');

    expect($propuesta->refresh()->status)->toBe('applied');
    expect($lote->refresh()->estado)->toBe('en_proceso');
});

test('una propuesta de baja confianza muestra que la estimacion es por defecto', function () {
    // S6: la baja confianza se aplicaba en silencio. El operario veia los
    // mismos numeros que una propuesta con historico real.
    $lote = Lote::factory()->create(['estado' => 'activo']);
    PropuestaAsignacion::factory()->lowConfidence()->for($lote, 'lote')->create([
        'status' => 'draft',
        'meta' => [
            'confidence' => 'low',
            'review_required' => true,
            'fallback_used' => 'global',
            'default_rates' => ['reason' => 'sin_historico'],
        ],
    ]);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSee('Estimación por defecto')
        ->assertSee('global');
});

test('el detalle muestra la cuadrilla y lo que falta', function () {
    // Lo que el capataz necesita discutir: cuantas cuadrillas, con que, y si
    // no alcanza con lo disponible.
    $lote = Lote::factory()->create(['estado' => 'activo']);
    PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'status' => 'draft',
        'meta' => [
            'confidence' => 'normal',
            'fallback_used' => 'task+species',
            'cuadrilla' => [
                'cuadrillas' => 2,
                'dias_por_ha' => 5,
                'dias_por_ha_origen' => 'historico',
                'duracion_dias' => 15,
                'personas_dia' => 8,
                'maquinas_dia' => 4,
                'requerimientos' => [
                    ['capacidad' => 'extraccion', 'maquinas' => 2, 'personas' => 2],
                    ['capacidad' => 'carga', 'maquinas' => 2, 'personas' => 2],
                ],
                'faltantes' => ['Corte mecánico (sin máquina libre)'],
            ],
        ],
    ]);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSee('Qué se propone')
        ->assertSee('días estimados de trabajo')
        ->assertSee('No alcanza con lo disponible')
        ->assertSee('Corte mecánico (sin máquina libre)');
});

test('confirmar sin cambios marca la propuesta como no modificada', function () {
    $lote = \App\Models\Lote::factory()->create(['estado' => 'activo']);
    $empleado = \App\Models\Empleado::factory()->create();

    $propuesta = \App\Models\PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'status' => 'draft',
        'meta' => ['seleccion_inicial' => ['empleados' => [$empleado->id_empleado], 'maquinarias' => [], 'insumos' => []]],
    ]);

    \App\Models\PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $this->mock(\App\Services\AutomaticAllocationService::class)->shouldIgnoreMissing();

    \Livewire\Livewire::actingAs($this->usuario)
        ->test(\App\Http\Livewire\AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar');

    $propuesta->refresh();

    expect($propuesta->meta['aplicacion']['modificada'])->toBeFalse()
        ->and($propuesta->meta['aplicacion']['cambios']['empleados'])->toBe(['agregados' => 0, 'quitados' => 0]);
});

test('confirmar con una seleccion distinta marca la propuesta como modificada', function () {
    $lote = \App\Models\Lote::factory()->create(['estado' => 'activo']);
    $propuesto = \App\Models\Empleado::factory()->create();
    $otro = \App\Models\Empleado::factory()->create();

    $propuesta = \App\Models\PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'status' => 'draft',
        'meta' => ['seleccion_inicial' => ['empleados' => [$propuesto->id_empleado], 'maquinarias' => [], 'insumos' => []]],
    ]);

    \App\Models\PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $otro->id_empleado,
        'selected' => true,
    ]);

    $this->mock(\App\Services\AutomaticAllocationService::class)->shouldIgnoreMissing();

    \Livewire\Livewire::actingAs($this->usuario)
        ->test(\App\Http\Livewire\AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar');

    $propuesta->refresh();

    expect($propuesta->meta['aplicacion']['modificada'])->toBeTrue()
        ->and($propuesta->meta['aplicacion']['cambios']['empleados'])->toBe(['agregados' => 1, 'quitados' => 1]);
});

test('el resumen de aceptacion cuenta solo las propuestas con medicion', function () {
    $lote = \App\Models\Lote::factory()->create();

    \App\Models\PropuestaAsignacion::factory()->applied()->for($lote, 'lote')->create([
        'meta' => ['aplicacion' => ['modificada' => false]],
    ]);
    \App\Models\PropuestaAsignacion::factory()->applied()->for($lote, 'lote')->create([
        'meta' => ['aplicacion' => ['modificada' => true]],
    ]);
    // Aplicada antes de existir la medicion: no entra en el porcentaje.
    \App\Models\PropuestaAsignacion::factory()->applied()->for($lote, 'lote')->create([
        'meta' => ['confidence' => 'normal'],
    ]);

    $resumen = \App\Services\PropuestaAsignacionService::resumenAceptacion();

    expect($resumen['total'])->toBe(3)
        ->and($resumen['con_metrica'])->toBe(2)
        ->and($resumen['sin_cambios'])->toBe(1)
        ->and($resumen['con_cambios'])->toBe(1)
        ->and($resumen['porcentaje'])->toBe(50.0);
});

test('el detalle muestra la cantidad de insumos para la primera semana', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);

    $unidad = \App\Models\UnidadMedida::factory()->create(['nombre' => 'litros']);
    $insumo = \App\Models\Insumo::factory()->create([
        'nombre' => 'Aceite de cadena',
        'id_unidad_medida' => $unidad->id_unidad_medida,
    ]);

    \App\Models\PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => 12.5,
        'stock_disponible' => 5,
        'cantidad_a_comprar' => 7.5,
        'costo_estimado_semana_1' => 250,
        'selected' => false,
    ]);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSee('Aceite de cadena')
        ->assertSee('necesita')
        ->assertSee('12,5')
        ->assertSee('en stock')
        ->assertSee('a comprar')
        ->assertSee('litros')
        ->assertSee('solo los tildados entran en la orden de compra');
});

test('el detalle avisa cuando un insumo no tiene consumo historico', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);
    $insumo = \App\Models\Insumo::factory()->create(['nombre' => 'Lima']);

    \App\Models\PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => null,
        'costo_estimado_semana_1' => null,
        'selected' => false,
    ]);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSee('sin consumo histórico');
});

test('confirmar genera la orden de compra con lo que falta', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);
    $empleado = Empleado::factory()->create();

    PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $insumo = \App\Models\Insumo::factory()->create(['nombre' => 'Aceite de cadena']);
    \App\Models\PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => 10,
        'stock_disponible' => 2,
        'cantidad_a_comprar' => 8,
        'selected' => true,
    ]);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar');

    $orden = \App\Models\OrdenCompra::with('items')->first();

    expect($orden)->not->toBeNull()
        ->and($orden->items)->toHaveCount(1)
        ->and((float) $orden->items->first()->cantidad_pedida)->toBe(8.0)
        ->and($propuesta->refresh()->meta['orden_compra']['numero'])->toBe($orden->numero);
});

test('se puede volver a generar desde el detalle de una propuesta abierta', function () {
    // Una propuesta es una foto: si se liberaron recursos hay que regenerarla.
    $lote = Lote::factory()->create([
        'estado' => 'activo',
        'main_task_type' => TaskType::TALA_RASA->value,
    ]);
    $tarea = LoteTarea::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
    ]);

    $vieja = PropuestaAsignacion::factory()->for($lote, 'lote')->create([
        'id_lote_tarea' => $tarea->id_lote_tarea,
        'tipo_tarea' => $tarea->tipo_tarea,
        'status' => 'draft',
    ]);

    $nueva = null;
    $this->mock(AutomaticAllocationService::class)
        ->shouldIgnoreMissing()
        ->shouldReceive('proposeForLoteTarea')
        ->once()
        ->andReturnUsing(function () use ($lote, $tarea, &$nueva) {
            $nueva = PropuestaAsignacion::factory()->for($lote, 'lote')->create([
                'id_lote_tarea' => $tarea->id_lote_tarea,
                'tipo_tarea' => $tarea->tipo_tarea,
                'status' => 'draft',
            ]);

            return $nueva;
        });

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSee('Volver a generar')
        ->assertSee('Generada el')
        ->call('generarAhora', $lote->id_lote)
        ->assertSet('selected_proposal_id', $nueva->id_allocation_proposal);

    expect($vieja->refresh()->status)->toBe('closed');
});

test('se puede cargar a mano la cantidad de un insumo sin historico', function () {
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);
    $insumo = \App\Models\Insumo::factory()->create(['nombre' => 'Lima', 'costo_unitario' => 10]);

    $fila = \App\Models\PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => null,
        'stock_disponible' => null,
        'cantidad_a_comprar' => null,
        'selected' => false,
    ]);

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->assertSee('Cargar cantidades')
        ->call('abrirCantidades')
        ->assertSet('panelCantidades', true)
        ->set('cantidadesInsumos.'.$fila->id_allocation_proposal_insumo, 10)
        ->call('guardarCantidades')
        ->assertSet('panelCantidades', false)
        ->assertSee('Cantidades de insumos guardadas');

    $fila->refresh();

    expect((float) $fila->cantidad_semana_1)->toBe(10.0)
        ->and((float) $fila->cantidad_a_comprar)->toBe(10.0);
});

test('no confirma una propuesta sin recursos seleccionados', function () {
    // Antes decia "Propuesta confirmada y aplicada" aunque no hubiera nada tildado
    // y el lote quedaba igual: exito falso.
    $lote = Lote::factory()->create(['estado' => 'activo']);
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);

    $this->mock(AutomaticAllocationService::class)->shouldIgnoreMissing();

    Livewire::actingAs($this->usuario)
        ->test(AllocationProposals::class, ['loteId' => $lote->id_lote])
        ->call('confirmar')
        ->assertSee('Seleccioná al menos una persona o una máquina para asignar.');

    expect($propuesta->refresh()->status)->toBe('draft');
});
