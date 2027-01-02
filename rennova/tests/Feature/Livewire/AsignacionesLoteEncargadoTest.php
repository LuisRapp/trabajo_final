<?php

namespace Tests\Feature\Livewire;

use App\Http\Livewire\AsignacionesLote;
use App\Models\Empleado;
use App\Models\Lote;
use App\Models\Usuario;
use App\Services\AsignacionLoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AsignacionesLoteEncargadoTest extends TestCase
{
    use RefreshDatabase;

    protected Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = usuarioConPermisos(['crear-asignaciones-lote', 'editar-asignaciones-lote', 'eliminar-asignaciones-lote']);
    }

    public function test_marca_encargado_en_slide_over_y_persiste_en_pivot(): void
    {
        $lote = Lote::factory()->activo()->create();
        $empleado1 = Empleado::factory()->create(['fecha_fin_actividades' => null]);
        $empleado2 = Empleado::factory()->create(['fecha_fin_actividades' => null]);

        $mock = \Mockery::mock(AsignacionLoteService::class)->makePartial();
        $mock->shouldReceive('asignarRecursos')
            ->once()
            ->andReturn([]);
        $mock->shouldReceive('designarEncargado')
            ->once()
            ->with($lote->id_lote, $empleado1->id_empleado)
            ->andReturnNull();
        $this->app->instance(AsignacionLoteService::class, $mock);

        Livewire::actingAs($this->usuario)
            ->test(AsignacionesLote::class)
            ->set('id_lote', $lote->id_lote)
            ->set('empleados_seleccionados', [$empleado1->id_empleado, $empleado2->id_empleado])
            ->set('encargado_id', $empleado1->id_empleado)
            ->call('guardar')
            ->assertHasNoErrors();
    }

    public function test_desmarcar_encargado_limpia_el_pivot(): void
    {
        $lote = Lote::factory()->activo()->create();
        $empleado = Empleado::factory()->create(['fecha_fin_actividades' => null]);

        $mock = \Mockery::mock(AsignacionLoteService::class)->makePartial();
        $mock->shouldReceive('asignarRecursos')
            ->once()
            ->andReturn([]);
        $mock->shouldReceive('designarEncargado')
            ->once()
            ->with($lote->id_lote, null)
            ->andReturnNull();
        $this->app->instance(AsignacionLoteService::class, $mock);

        Livewire::actingAs($this->usuario)
            ->test(AsignacionesLote::class)
            ->set('id_lote', $lote->id_lote)
            ->set('empleados_seleccionados', [$empleado->id_empleado])
            ->set('encargado_id', null)
            ->call('guardar')
            ->assertHasNoErrors();
    }

    public function test_encargado_fuera_de_la_cuadrilla_es_rechazado(): void
    {
        $lote = Lote::factory()->activo()->create();
        $empleadoEnCuadrilla = Empleado::factory()->create(['fecha_fin_actividades' => null]);
        $empleadoAjeno = Empleado::factory()->create(['fecha_fin_actividades' => null]);

        $lote->empleados()->attach($empleadoEnCuadrilla->id_empleado);

        $mock = \Mockery::mock(AsignacionLoteService::class)->makePartial();
        $mock->shouldReceive('asignarRecursos')
            ->never();
        $this->app->instance(AsignacionLoteService::class, $mock);

        Livewire::actingAs($this->usuario)
            ->test(AsignacionesLote::class)
            ->set('id_lote', $lote->id_lote)
            ->set('empleados_seleccionados', [$empleadoEnCuadrilla->id_empleado])
            ->set('encargado_id', $empleadoAjeno->id_empleado)
            ->call('guardar')
            ->assertHasErrors(['encargado_id']);
    }

    public function test_el_historial_muestra_quien_es_el_encargado(): void
    {
        $lote = Lote::factory()->activo()->create();
        $empleado = Empleado::factory()->create(['fecha_fin_actividades' => null]);

        $lote->empleados()->attach($empleado->id_empleado, ['es_encargado' => true]);

        Livewire::actingAs($this->usuario)
            ->test(AsignacionesLote::class)
            ->assertSee($empleado->apellido.' · Encargado');
    }

    public function test_cargar_asignaciones_carga_encargado_desde_pivot(): void
    {
        $lote = Lote::factory()->activo()->create();
        $empleado = Empleado::factory()->create(['fecha_fin_actividades' => null]);

        $lote->empleados()->attach($empleado->id_empleado, ['es_encargado' => true]);

        $component = Livewire::actingAs($this->usuario)
            ->test(AsignacionesLote::class)
            ->set('id_lote', $lote->id_lote)
            ->call('cargarAsignaciones');

        $component->assertSet('encargado_id', $empleado->id_empleado);
    }
}
