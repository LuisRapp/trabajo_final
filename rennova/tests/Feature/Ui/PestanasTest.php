<?php

use App\Http\Livewire\Adelantos;
use App\Http\Livewire\Cargas;
use App\Http\Livewire\CategoriasMadera;
use App\Http\Livewire\Choferes;
use App\Http\Livewire\Clientes;
use App\Http\Livewire\Empleados;
use App\Http\Livewire\HistoricoCostosMaquinarias;
use App\Http\Livewire\HistoricoRolesLaborales;
use App\Http\Livewire\Insumos;
use App\Http\Livewire\ListaPrecios;
use App\Http\Livewire\Lotes;
use App\Http\Livewire\Mantenimientos;
use App\Http\Livewire\Maquinarias;
use App\Http\Livewire\PartesDiarios;
use App\Http\Livewire\Proveedores;
use App\Http\Livewire\Recibos;
use App\Http\Livewire\RolesLaborales;
use App\Http\Livewire\TipoMantenimiento;
use App\Http\Livewire\TiposMaquinaria;
use App\Http\Livewire\UnidadesMedida;
use App\Http\Livewire\Usuarios;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

dataset('pantallas_con_panel', [
    'clientes' => [Clientes::class, ['ver-clientes', 'crear-clientes', 'editar-clientes'], 'Nuevo cliente'],
    'proveedores' => [Proveedores::class, ['ver-proveedores', 'crear-proveedores', 'editar-proveedores'], 'Nuevo proveedor'],
    'insumos' => [Insumos::class, ['ver-insumos', 'crear-insumos', 'editar-insumos'], 'Nuevo insumo'],
    'empleados' => [Empleados::class, ['ver-empleados', 'crear-empleados', 'editar-empleados'], 'Nuevo empleado'],
    'choferes' => [Choferes::class, ['ver-choferes', 'crear-choferes', 'editar-choferes'], 'Nuevo chofer'],
    'usuarios' => [Usuarios::class, ['ver-usuarios', 'crear-usuarios', 'editar-usuarios'], 'Nuevo usuario'],
    'maquinarias' => [Maquinarias::class, ['ver-maquinarias', 'crear-maquinarias', 'editar-maquinarias'], 'Nueva maquinaria'],
    'adelantos' => [Adelantos::class, ['ver-adelantos', 'crear-adelantos', 'editar-adelantos'], 'Nuevo adelanto'],
    'recibos' => [Recibos::class, ['ver-recibos', 'crear-recibos', 'editar-recibos'], 'Nuevo recibo'],
    'roles-laborales' => [RolesLaborales::class, ['ver-roles-laborales', 'crear-roles-laborales', 'editar-roles-laborales'], 'Nuevo rol'],
    'historico-roles' => [HistoricoRolesLaborales::class, ['ver-historico-roles-laborales', 'crear-historico-roles-laborales', 'editar-historico-roles-laborales'], 'Nuevo histórico'],
    'categorias-madera' => [CategoriasMadera::class, ['ver-categorias-madera', 'crear-categorias-madera', 'editar-categorias-madera'], 'Nueva categoría'],
    'unidades-medida' => [UnidadesMedida::class, ['ver-unidades-medida', 'crear-unidades-medida', 'editar-unidades-medida'], 'Nueva unidad'],
    'lista-precios' => [ListaPrecios::class, ['ver-lista-precios', 'crear-lista-precios', 'editar-lista-precios'], 'Nuevo precio'],
    'tipos-maquinaria' => [TiposMaquinaria::class, ['ver-tipos-maquinaria', 'crear-tipos-maquinaria', 'editar-tipos-maquinaria'], 'Nuevo tipo'],
    'tipos-mantenimiento' => [TipoMantenimiento::class, ['ver-tipos-mantenimiento', 'crear-tipos-mantenimiento', 'editar-tipos-mantenimiento'], 'Nuevo tipo'],
    'lotes' => [Lotes::class, ['ver-lotes', 'crear-lotes', 'editar-lotes'], 'Nuevo lote'],
    'cargas' => [Cargas::class, ['ver-cargas', 'crear-cargas', 'editar-cargas'], 'Nueva carga'],
    'mantenimientos' => [Mantenimientos::class, ['ver-mantenimientos', 'crear-mantenimientos', 'editar-mantenimientos'], 'Nueva orden'],
    'historico-costos' => [HistoricoCostosMaquinarias::class, ['ver-historico-costos-maquinarias', 'crear-historico-costos-maquinarias', 'editar-historico-costos-maquinarias'], 'Nuevo costo'],
]);

dataset('pantallas_con_wizard', [
    'partes-diarios' => [PartesDiarios::class, ['ver-partes-diarios', 'crear-partes-diarios', 'editar-partes-diarios'], 'Nuevo parte'],
]);

test('cada pantalla migrada abre el alta en un panel lateral y no usa pestanas', function (string $componente, array $permisos, string $botonAlta) {
    $usuario = usuarioConPermisos($permisos);

    $componente = Livewire::actingAs($usuario)->test($componente);

    $componente->assertSee($botonAlta)
        ->assertDontSeeHtml('role="tablist"')
        ->call('nuevo')
        ->assertSet('tab_activo', 'nuevo')
        ->assertSeeHtml('role="dialog"');

    $componente->call('cerrarPanel')
        ->assertSet('tab_activo', 'listado')
        ->assertDontSeeHtml('role="dialog"');
})->with('pantallas_con_panel');

test('la pantalla de wizard usa boton en vez de pestanas y conserva el borrador al volver', function (string $componente, array $permisos, string $botonAlta) {
    $usuario = usuarioConPermisos($permisos);

    $componente = Livewire::actingAs($usuario)->test($componente);

    $componente->assertSee($botonAlta)
        ->assertDontSeeHtml('role="tablist"')
        ->set('tab_activo', 'nuevo')
        ->assertSee('Nuevo Parte Diario');

    $componente->call('cerrarPanel')
        ->assertSet('tab_activo', 'listado');
})->with('pantallas_con_wizard');

test('sin permiso de alta no se muestra ni el boton ni el panel', function () {
    $usuario = usuarioConPermisos(['ver-empleados']);

    Livewire::actingAs($usuario)
        ->test(Empleados::class)
        ->assertDontSee('Nuevo empleado')
        ->assertDontSeeHtml('role="dialog"');
});

test('ninguna vista arma las pestanas a mano', function () {
    $infractores = collect(File::allFiles(resource_path('views')))
        ->reject(fn ($archivo): bool => str_ends_with($archivo->getPathname(), 'components/tab-nav.blade.php'))
        ->filter(fn ($archivo): bool => str_contains(File::get($archivo->getPathname()), 'role="tablist"'))
        ->map(fn ($archivo): string => $archivo->getRelativePathname())
        ->values();

    expect($infractores)->toBeEmpty(
        'Estas vistas todavia dibujan las pestanas a mano en vez de usar <x-tab-nav>: '.$infractores->implode(', ')
    );
});
