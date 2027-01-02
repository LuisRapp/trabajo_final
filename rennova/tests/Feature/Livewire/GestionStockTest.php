<?php

namespace Tests\Feature\Livewire;

use App\Http\Livewire\GestionStock;
use App\Models\Insumo;
use App\Models\LoteInventario;
use App\Models\MovimientoStock;
use App\Models\OrdenCompra;
use App\Models\Proveedor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GestionStockTest extends TestCase
{
    use RefreshDatabase;

    protected Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = usuarioConPermisos(['crear-gestion-stock']);
    }

    // =========================================================================
    // Ajuste de salida (FIFO)
    // =========================================================================

    public function test_ajuste_de_salida_descuenta_por_fifo(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::create([
            'id_insumo' => $insumo->id_insumo,
            'cantidad_inicial' => 10,
            'cantidad_disponible' => 10,
            'precio_unitario' => 50,
            'costo_total' => 500,
            'fecha_compra' => now()->toDateString(),
            'agotado' => false,
        ]);

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('id_insumo', $insumo->id_insumo)
            ->set('tipo_movimiento', 'ajuste_salida')
            ->set('cantidad', 4)
            ->set('fecha_compra', now()->toDateString())
            ->call('guardar')
            ->assertHasNoErrors();

        expect(
            (float) LoteInventario::where('id_insumo', $insumo->id_insumo)->sum('cantidad_disponible')
        )->toBe(6.0);
    }

    public function test_una_devolucion_descuenta_stock(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::create([
            'id_insumo' => $insumo->id_insumo,
            'cantidad_inicial' => 10,
            'cantidad_disponible' => 10,
            'precio_unitario' => 50,
            'costo_total' => 500,
            'fecha_compra' => now()->toDateString(),
            'agotado' => false,
        ]);

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('id_insumo', $insumo->id_insumo)
            ->set('tipo_movimiento', 'devolucion')
            ->set('cantidad', 4)
            ->set('fecha_compra', now()->toDateString())
            ->call('guardar')
            ->assertHasNoErrors();

        expect(
            (float) LoteInventario::where('id_insumo', $insumo->id_insumo)->sum('cantidad_disponible')
        )->toBe(6.0);
    }

    public function test_la_pantalla_no_habla_de_fifo(): void
    {
        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->assertDontSee('FIFO');
    }

    public function test_ajuste_de_salida_mayor_al_stock_se_rechaza_y_no_cambia_nada(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::create([
            'id_insumo' => $insumo->id_insumo,
            'cantidad_inicial' => 5,
            'cantidad_disponible' => 5,
            'precio_unitario' => 50,
            'costo_total' => 250,
            'fecha_compra' => now()->toDateString(),
            'agotado' => false,
        ]);

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('id_insumo', $insumo->id_insumo)
            ->set('tipo_movimiento', 'ajuste_salida')
            ->set('cantidad', 10)
            ->set('fecha_compra', now()->toDateString())
            ->call('guardar')
            ->assertSee('Stock insuficiente');

        expect(
            (float) LoteInventario::where('id_insumo', $insumo->id_insumo)->sum('cantidad_disponible')
        )->toBe(5.0);
    }

    // =========================================================================
    // Render / Mount
    // =========================================================================

    public function test_component_renders_successfully(): void
    {
        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->assertStatus(200);
    }

    public function test_por_defecto_muestra_lotes_de_meses_anteriores_y_el_filtro_de_insumo_los_encuentra(): void
    {
        $insumo = Insumo::factory()->create(['nombre' => 'Hidro 98']);
        LoteInventario::factory()->create([
            'id_insumo' => $insumo->id_insumo,
            'fecha_compra' => now()->subMonths(2)->format('Y-m-d'),
        ]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class);

        $this->assertCount(1, $component->viewData('lotes'));

        $component->set('filtro_insumo', (string) $insumo->id_insumo);

        $this->assertCount(1, $component->viewData('lotes'));
    }

    public function test_mount_setea_fecha_de_compra_y_no_filtra_por_periodo(): void
    {
        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class);

        $this->assertEquals(
            now()->format('Y-m-d'),
            $component->get('fecha_compra')
        );
        // El período arranca vacío: por defecto la tabla muestra todo el stock.
        $this->assertSame('', $component->get('filtro_fecha_inicio'));
        $this->assertSame('', $component->get('filtro_fecha_fin'));
    }

    // =========================================================================
    // Validaciones
    // =========================================================================

    public function test_validacion_campos_requeridos(): void
    {
        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('lineas', [['id_insumo' => '', 'cantidad' => '', 'precio_unitario' => '']])
            ->set('fecha_compra', '')
            ->call('guardar')
            ->assertHasErrors(['lineas.0.id_insumo', 'lineas.0.cantidad', 'lineas.0.precio_unitario', 'fecha_compra']);
    }

    public function test_validacion_insumo_debe_existir(): void
    {
        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('lineas', [['id_insumo' => 99999, 'cantidad' => 10, 'precio_unitario' => 100]])
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('tipo_movimiento', 'compra')
            ->call('guardar')
            ->assertHasErrors(['lineas.0.id_insumo' => 'exists']);
    }

    public function test_validacion_cantidad_minima(): void
    {
        $insumo = Insumo::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('lineas', [['id_insumo' => $insumo->id_insumo, 'cantidad' => 0, 'precio_unitario' => 100]])
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('tipo_movimiento', 'compra')
            ->call('guardar')
            ->assertHasErrors(['lineas.0.cantidad' => 'min']);
    }

    public function test_validacion_precio_minimo(): void
    {
        $insumo = Insumo::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('lineas', [['id_insumo' => $insumo->id_insumo, 'cantidad' => 10, 'precio_unitario' => 0]])
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('tipo_movimiento', 'compra')
            ->call('guardar')
            ->assertHasErrors(['lineas.0.precio_unitario' => 'min']);
    }

    public function test_validacion_tipo_movimiento_valido(): void
    {
        $insumo = Insumo::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('id_insumo', $insumo->id_insumo)
            ->set('cantidad', 10)
            ->set('precio_unitario', 100)
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('tipo_movimiento', 'invalido')
            ->call('guardar')
            ->assertHasErrors(['tipo_movimiento' => 'in']);
    }

    // =========================================================================
    // Guardar
    // =========================================================================

    public function test_guardar_entrada_exitosa(): void
    {
        $insumo = Insumo::factory()->create();
        $proveedor = Proveedor::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('lineas', [['id_insumo' => $insumo->id_insumo, 'cantidad' => 100, 'precio_unitario' => 50]])
            ->set('id_proveedor', $proveedor->id_proveedor)
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('tipo_movimiento', 'compra')
            ->set('numero_factura', 'FA-12345')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('lotes_inventario', [
            'id_insumo' => $insumo->id_insumo,
            'cantidad_inicial' => 100,
            'precio_unitario' => 50,
        ]);
    }

    public function test_guardar_con_tipo_invalido_falla(): void
    {
        $insumo = Insumo::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('id_insumo', $insumo->id_insumo)
            ->set('cantidad', 10)
            ->set('precio_unitario', 100)
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('tipo_movimiento', 'venta')
            ->call('guardar')
            ->assertHasErrors(['tipo_movimiento']);
    }

    public function test_guardar_con_cantidad_negativa_falla(): void
    {
        $insumo = Insumo::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('lineas', [['id_insumo' => $insumo->id_insumo, 'cantidad' => -5, 'precio_unitario' => 100]])
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('tipo_movimiento', 'compra')
            ->call('guardar')
            ->assertHasErrors(['lineas.0.cantidad']);
    }

    // =========================================================================
    // Filtros
    // =========================================================================

    public function test_filtro_por_estado_disponibles(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::factory()->disponible()->create(['id_insumo' => $insumo->id_insumo]);
        LoteInventario::factory()->agotado()->create(['id_insumo' => $insumo->id_insumo]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('filtro_estado', 'disponibles');

        $lotes = $component->viewData('lotes');
        $this->assertTrue($lotes->every(fn ($l) => ! $l->agotado));
    }

    public function test_filtro_por_estado_agotados(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::factory()->disponible()->create(['id_insumo' => $insumo->id_insumo]);
        LoteInventario::factory()->agotado()->create(['id_insumo' => $insumo->id_insumo]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('filtro_estado', 'agotados');

        $lotes = $component->viewData('lotes');
        $this->assertTrue($lotes->every(fn ($l) => $l->agotado));
    }

    public function test_filtro_por_estado_todos(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::factory()->disponible()->create([
            'id_insumo' => $insumo->id_insumo,
            'fecha_compra' => now()->subDays(5),
        ]);
        LoteInventario::factory()->agotado()->create([
            'id_insumo' => $insumo->id_insumo,
            'fecha_compra' => now()->subDays(3),
        ]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('filtro_estado', 'todos')
            ->call('$refresh');

        $lotes = $component->viewData('lotes');
        $this->assertGreaterThanOrEqual(2, $lotes->count());
    }

    public function test_filtro_por_insumo(): void
    {
        $insumo1 = Insumo::factory()->create();
        $insumo2 = Insumo::factory()->create();
        LoteInventario::factory()->create(['id_insumo' => $insumo1->id_insumo]);
        LoteInventario::factory()->create(['id_insumo' => $insumo2->id_insumo]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('filtro_insumo', $insumo1->id_insumo)
            ->set('filtro_estado', 'todos');

        $lotes = $component->viewData('lotes');
        $this->assertTrue($lotes->every(fn ($l) => $l->id_insumo === $insumo1->id_insumo));
    }

    public function test_filtro_por_proveedor(): void
    {
        $proveedor1 = Proveedor::factory()->create();
        $proveedor2 = Proveedor::factory()->create();
        $insumo = Insumo::factory()->create();
        LoteInventario::factory()->create(['id_insumo' => $insumo->id_insumo, 'id_proveedor' => $proveedor1->id_proveedor]);
        LoteInventario::factory()->create(['id_insumo' => $insumo->id_insumo, 'id_proveedor' => $proveedor2->id_proveedor]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('filtro_proveedor', $proveedor1->id_proveedor)
            ->set('filtro_estado', 'todos');

        $lotes = $component->viewData('lotes');
        $this->assertTrue($lotes->every(fn ($l) => $l->id_proveedor === $proveedor1->id_proveedor));
    }

    public function test_filtro_por_rango_fechas(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::factory()->create([
            'id_insumo' => $insumo->id_insumo,
            'fecha_compra' => now()->subDays(5)->format('Y-m-d'),
        ]);
        LoteInventario::factory()->create([
            'id_insumo' => $insumo->id_insumo,
            'fecha_compra' => now()->subDays(60)->format('Y-m-d'),
        ]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('filtro_fecha_inicio', now()->subDays(7)->format('Y-m-d'))
            ->set('filtro_fecha_fin', now()->format('Y-m-d'))
            ->set('filtro_estado', 'todos');

        $lotes = $component->viewData('lotes');
        $this->assertTrue($lotes->every(fn ($l) => $l->fecha_compra->gte(now()->subDays(7))));
    }

    public function test_limpiar_filtros_resetea_valores(): void
    {
        $insumo = Insumo::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('filtro_insumo', $insumo->id_insumo)
            ->set('filtro_proveedor', '1')
            ->set('filtro_tipo', 'compra')
            ->set('filtro_estado', 'agotados')
            ->call('limpiarFiltros')
            ->assertSet('filtro_insumo', '')
            ->assertSet('filtro_proveedor', '')
            ->assertSet('filtro_tipo', '')
            ->assertSet('filtro_estado', 'disponibles');
    }

    // =========================================================================
    // Estadísticas
    // =========================================================================

    public function test_estadisticas_calcula_correctamente(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::factory()->create([
            'id_insumo' => $insumo->id_insumo,
            'cantidad_inicial' => 100,
            'cantidad_disponible' => 100,
            'precio_unitario' => 50,
            'agotado' => false,
        ]);
        LoteInventario::factory()->create([
            'id_insumo' => $insumo->id_insumo,
            'cantidad_inicial' => 200,
            'cantidad_disponible' => 200,
            'precio_unitario' => 25,
            'agotado' => false,
        ]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class);

        $estadisticas = $component->viewData('estadisticas');
        $this->assertEquals(2, $estadisticas['total_lotes']);
        $this->assertEquals(300, $estadisticas['stock_total']);
        $this->assertEquals(10000, $estadisticas['valor_inventario']);
    }

    public function test_los_indicadores_siguen_los_mismos_filtros_que_la_tabla(): void
    {
        $insumo1 = Insumo::factory()->create();
        $insumo2 = Insumo::factory()->create();

        LoteInventario::factory()->create([
            'id_insumo' => $insumo1->id_insumo,
            'cantidad_inicial' => 100,
            'cantidad_disponible' => 100,
            'precio_unitario' => 10,
            'fecha_compra' => now()->subMonths(3)->format('Y-m-d'),
        ]);
        LoteInventario::factory()->create([
            'id_insumo' => $insumo2->id_insumo,
            'cantidad_inicial' => 50,
            'cantidad_disponible' => 50,
            'precio_unitario' => 10,
            'fecha_compra' => now()->subDays(2)->format('Y-m-d'),
        ]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class);

        $this->assertEquals(2, $component->viewData('estadisticas')['total_lotes']);

        $component->set('filtro_insumo', (string) $insumo1->id_insumo);
        $estadisticas = $component->viewData('estadisticas');

        $this->assertEquals(1, $estadisticas['total_lotes']);
        $this->assertEquals(100, $estadisticas['stock_total']);
        $this->assertEquals(1000, $estadisticas['valor_inventario']);

        $component->set('filtro_insumo', '');
        $component->set('filtro_fecha_inicio', now()->subDays(7)->format('Y-m-d'));
        $component->set('filtro_fecha_fin', now()->format('Y-m-d'));

        $this->assertEquals(1, $component->viewData('estadisticas')['total_lotes']);
    }

    public function test_lotes_proximos_a_agotar(): void
    {
        $insumo = Insumo::factory()->create();
        LoteInventario::factory()->proximoAgotar()->create(['id_insumo' => $insumo->id_insumo]);
        LoteInventario::factory()->disponible()->create([
            'id_insumo' => $insumo->id_insumo,
            'cantidad_inicial' => 100,
            'cantidad_disponible' => 80,
        ]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class);

        $estadisticas = $component->viewData('estadisticas');
        $this->assertEquals(1, $estadisticas['lotes_proximos_agotar']);
    }

    // =========================================================================
    // Detalle
    // =========================================================================

    public function test_ver_detalle_carga_lote_con_movimientos(): void
    {
        $insumo = Insumo::factory()->create();
        $lote = LoteInventario::factory()->create(['id_insumo' => $insumo->id_insumo]);
        MovimientoStock::factory()->create([
            'id_insumo' => $insumo->id_insumo,
            'id_lote_inventario' => $lote->id_lote_inventario,
        ]);

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('verDetalle', $lote->id_lote_inventario)
            ->assertSet('loteSeleccionado.id_lote_inventario', $lote->id_lote_inventario);
    }

    public function test_cerrar_detalle_limpia_estado(): void
    {
        $insumo = Insumo::factory()->create();
        $lote = LoteInventario::factory()->create(['id_insumo' => $insumo->id_insumo]);

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('verDetalle', $lote->id_lote_inventario)
            ->call('cerrarDetalle')
            ->assertSet('loteSeleccionado', null);
    }

    // =========================================================================
    // Edge cases
    // =========================================================================

    public function test_exportar_reporte_redirige_a_la_descarga_con_los_filtros(): void
    {
        $usuario = usuarioConPermisos(['ver-gestion-stock', 'crear-gestion-stock']);

        $componente = Livewire::actingAs($usuario)->test(GestionStock::class);

        $esperado = route('reportes.stock', array_filter([
            'estado' => 'disponibles',
            'desde' => $componente->get('filtro_fecha_inicio') ?: null,
            'hasta' => $componente->get('filtro_fecha_fin') ?: null,
        ]));

        $componente->call('exportarReporte')->assertRedirect($esperado);
    }

    public function test_la_descarga_de_stock_devuelve_un_csv_con_los_lotes(): void
    {
        $usuario = usuarioConPermisos(['ver-gestion-stock']);
        $insumo = Insumo::factory()->create(['nombre' => 'Insumo Exportable']);

        LoteInventario::create([
            'id_insumo' => $insumo->id_insumo,
            'cantidad_inicial' => 10,
            'cantidad_disponible' => 10,
            'precio_unitario' => 5,
            'costo_total' => 50,
            'fecha_compra' => now()->toDateString(),
            'agotado' => false,
        ]);

        $respuesta = $this->actingAs($usuario)->get(route('reportes.stock'));

        $respuesta->assertOk();
        $this->assertStringContainsString('text/csv', $respuesta->headers->get('Content-Type'));
        $this->assertStringContainsString('stock-', $respuesta->headers->get('Content-Disposition'));
        $this->assertStringContainsString('Insumo Exportable', $respuesta->streamedContent());
    }

    public function test_filtra_los_lotes_por_orden_de_compra(): void
    {
        $insumo = Insumo::factory()->create(['nombre' => 'Aceite de cadena']);

        $orden = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
        $orden->update(['numero' => 'OC-000123']);

        \App\Services\InventarioService::registrarEntrada($insumo->id_insumo, 5, 10, ['id_orden_compra' => $orden->id]);
        \App\Services\InventarioService::registrarEntrada($insumo->id_insumo, 3, 10, ['motivo' => 'Compra urgente']);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('filtro_orden', (string) $orden->id);

        $lotes = $component->viewData('lotes');
        $this->assertCount(1, $lotes);
        $this->assertSame('OC-000123', $lotes->first()->orden_numero);

        $component->set('filtro_orden', 'sin');
        $lotes = $component->viewData('lotes');
        $this->assertCount(1, $lotes);
        $this->assertNull($lotes->first()->orden_numero);
    }

    public function test_el_filtro_de_ordenes_busca_en_la_base_y_solo_devuelve_las_que_tienen_movimientos(): void
    {
        $insumo = Insumo::factory()->create(['nombre' => 'Aceite de cadena']);

        $conMovimientos = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
        $conMovimientos->update(['numero' => 'OC-000111']);

        $sinMovimientos = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
        $sinMovimientos->update(['numero' => 'OC-000222']);

        \App\Services\InventarioService::registrarEntrada($insumo->id_insumo, 5, 10, ['id_orden_compra' => $conMovimientos->id]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('busquedaFiltroOrden', 'oc-000');

        $valores = collect($component->instance()->resultadosFiltroOrdenes)->pluck('value')->all();

        $this->assertContains((string) $conMovimientos->id, $valores);
        $this->assertNotContains((string) $sinMovimientos->id, $valores);
    }

    public function test_el_filtro_de_insumos_busca_al_escribir_y_no_lista_todo_el_catalogo(): void
    {
        Insumo::factory()->create(['nombre' => 'Aceite de cadena']);
        Insumo::factory()->create(['nombre' => 'Hidrógeno']);
        Insumo::factory()->create(['nombre' => 'Lima']);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->set('busquedaFiltroInsumo', 'hidro');

        $etiquetas = collect($component->instance()->resultadosFiltroInsumos)->pluck('label')->all();

        $this->assertSame(['Hidrógeno'], $etiquetas);
    }

    public function test_la_pestana_de_ordenes_muestra_las_ordenes(): void
    {
        $orden = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
        $orden->update(['numero' => 'OC-000777']);

        $usuario = usuarioConPermisos(['ver-gestion-stock', 'ver-ordenes-compra']);

        $component = Livewire::actingAs($usuario)
            ->test(GestionStock::class)
            ->assertSee('Lotes de inventario')
            ->assertSee('Órdenes de compra')
            ->set('tab', 'ordenes')
            ->assertSee('OC-000777');

        $this->assertSame('ordenes', $component->get('tab'));
    }

    public function test_una_compra_puede_traer_varios_insumos_y_se_imputa_a_la_orden(): void
    {
        $uno = Insumo::factory()->create(['nombre' => 'Aceite de cadena', 'costo_unitario' => 10]);
        $dos = Insumo::factory()->create(['nombre' => 'Lima', 'costo_unitario' => 5]);

        $orden = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
        $orden->update(['numero' => 'OC-000321']);
        foreach ([$uno, $dos] as $insumo) {
            \App\Models\OrdenCompraItem::create([
                'id_orden_compra' => $orden->id,
                'id_insumo' => $insumo->id_insumo,
                'cantidad_pedida' => 10,
            ]);
        }

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('id_orden_compra', (string) $orden->id)
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('lineas', [
                ['id_insumo' => $uno->id_insumo, 'cantidad' => 6, 'precio_unitario' => 10],
                ['id_insumo' => $dos->id_insumo, 'cantidad' => 4, 'precio_unitario' => 7],
            ])
            ->call('guardar')
            ->assertHasNoErrors();

        $orden = $orden->fresh(['items', 'movimientos']);

        $this->assertCount(2, $orden->movimientos);
        $this->assertSame(88.0, $orden->total_real);
        $this->assertSame('recibida_parcial', $orden->estado);
        $this->assertDatabaseHas('movimiento_stocks', [
            'id_orden_compra' => $orden->id,
            'id_insumo' => $uno->id_insumo,
            'cantidad' => 6,
        ]);
    }

    public function test_una_entrada_sin_orden_sigue_funcionando(): void
    {
        $insumo = Insumo::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('lineas', [['id_insumo' => $insumo->id_insumo, 'cantidad' => 3, 'precio_unitario' => 9]])
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('movimiento_stocks', [
            'id_insumo' => $insumo->id_insumo,
            'id_orden_compra' => null,
            'cantidad' => 3,
        ]);
    }

    public function test_rechaza_un_insumo_que_no_pertenece_a_la_orden(): void
    {
        $deLaOrden = Insumo::factory()->create();
        $ajeno = Insumo::factory()->create();

        $orden = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
        $orden->update(['numero' => 'OC-000322']);
        \App\Models\OrdenCompraItem::create([
            'id_orden_compra' => $orden->id,
            'id_insumo' => $deLaOrden->id_insumo,
            'cantidad_pedida' => 5,
        ]);

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('id_orden_compra', (string) $orden->id)
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('lineas', [['id_insumo' => $ajeno->id_insumo, 'cantidad' => 1, 'precio_unitario' => 10]])
            ->call('guardar');

        $this->assertDatabaseMissing('movimiento_stocks', ['id_insumo' => $ajeno->id_insumo]);
    }

    public function test_rechaza_el_mismo_insumo_dos_veces(): void
    {
        $insumo = Insumo::factory()->create();

        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('fecha_compra', now()->format('Y-m-d'))
            ->set('lineas', [
                ['id_insumo' => $insumo->id_insumo, 'cantidad' => 1, 'precio_unitario' => 10],
                ['id_insumo' => $insumo->id_insumo, 'cantidad' => 2, 'precio_unitario' => 10],
            ])
            ->call('guardar')
            ->assertHasErrors(['lineas.0.id_insumo', 'lineas.1.id_insumo']);
    }

    public function test_agrega_insumos_desde_el_buscador(): void
    {
        $aceite = Insumo::factory()->create(['nombre' => 'Aceite de cadena']);
        $lima = Insumo::factory()->create(['nombre' => 'Lima']);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('busquedaInsumo', 'aceite')
            ->assertSee('Aceite de cadena')
            ->call('agregarInsumo', $aceite->id_insumo)
            ->call('agregarInsumo', $lima->id_insumo);

        $this->assertCount(2, $component->get('lineas'));
        $this->assertSame('', $component->get('lineas.0.precio_unitario'));
    }

    public function test_al_elegir_una_orden_precarga_los_pendientes_sin_precio(): void
    {
        $insumo = Insumo::factory()->create();

        $orden = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
        $orden->update(['numero' => 'OC-000555']);
        \App\Models\OrdenCompraItem::create([
            'id_orden_compra' => $orden->id,
            'id_insumo' => $insumo->id_insumo,
            'cantidad_pedida' => 7,
        ]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('id_orden_compra', (string) $orden->id);

        $this->assertCount(1, $component->get('lineas'));
        $this->assertSame('7.00', number_format((float) $component->get('lineas.0.cantidad'), 2));
        $this->assertSame('', $component->get('lineas.0.precio_unitario'));
    }

    public function test_busca_y_elige_la_orden_desde_el_buscador(): void
    {
        $insumo = Insumo::factory()->create();

        $orden = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
        $orden->update(['numero' => 'OC-000888']);
        \App\Models\OrdenCompraItem::create([
            'id_orden_compra' => $orden->id,
            'id_insumo' => $insumo->id_insumo,
            'cantidad_pedida' => 4,
        ]);

        $component = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('busquedaOrden', 'OC-000888')
            ->assertSee('OC-000888')
            ->call('seleccionarOrden', $orden->id);

        $this->assertSame((string) $orden->id, $component->get('id_orden_compra'));
        $this->assertCount(1, $component->get('lineas'));

        $component->call('quitarOrden');

        $this->assertSame('', $component->get('id_orden_compra'));
        $this->assertCount(0, $component->get('lineas'));
    }

    public function test_el_buscador_de_insumos_ignora_mayusculas_y_acentos(): void
    {
        Insumo::factory()->create(['nombre' => 'Hidrógeno']);

        $componente = Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->set('busquedaInsumo', 'HIDRO');

        $this->assertCount(1, $componente->viewData('resultadosInsumos'));

        $componente->set('busquedaInsumo', 'hidro');

        $this->assertCount(1, $componente->viewData('resultadosInsumos'));
    }

    public function test_el_ingreso_no_muestra_el_mensaje_de_orden(): void
    {
        Livewire::actingAs($this->usuario)
            ->test(GestionStock::class)
            ->call('abrirModal')
            ->set('tipo_movimiento', 'compra')
            ->assertDontSee('Sin orden = compra directa');
    }
}
