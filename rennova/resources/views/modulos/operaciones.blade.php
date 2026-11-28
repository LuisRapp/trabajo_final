@extends('layouts.app')

@section('content')
<div class="page-shell">
    <x-ui.page-header
        title="Operaciones Diarias"
        description="Proveedores, insumos y partes diarios de trabajo."
        icon="clipboard-document-check"
    />

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @can('ver-proveedores')
            <x-ui.module-card
                titulo="Proveedores"
                descripcion="Administración de proveedores y gestión de compras."
                icono="truck"
                :href="route('proveedores.index')"
            />
        @endcan

        @can('ver-insumos')
            <x-ui.module-card
                titulo="Insumos"
                descripcion="Control de inventario de insumos y materiales."
                icono="cube"
                :href="route('insumos.index')"
            />
        @endcan

        @can('ver-gestion-stock')
            <x-ui.module-card
                titulo="Control de Stock"
                descripcion="Stock de insumos con trazabilidad de lotes y costos."
                icono="square-3-stack-3d"
                :href="route('modulos.operaciones.gestionstock')"
                accion="Abrir"
            />
        @endcan

        @can('ver-partes-diarios')
            <x-ui.module-card
                titulo="Partes Diarios"
                descripcion="Registro y control de partes diarios de trabajo."
                icono="clipboard-document-check"
                :href="route('partes-diarios.index')"
            />
        @endcan

        @can('ver-unidades-medida')
            <x-ui.module-card
                titulo="Unidades de Medida"
                descripcion="Configuración de unidades de medida del sistema."
                icono="scale"
                :href="route('unidades-medida.index')"
            />
        @endcan
    </div>
</div>
@endsection
