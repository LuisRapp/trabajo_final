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
                title="Proveedores"
                description="Administración de proveedores y gestión de compras."
                icon="truck"
                :href="route('proveedores.index')"
            />
        @endcan

        @can('ver-insumos')
            <x-ui.module-card
                title="Insumos"
                description="Control de inventario de insumos y materiales."
                icon="cube"
                :href="route('insumos.index')"
            />
        @endcan

        @can('ver-gestion-stock')
            <x-ui.module-card
                title="Control de Stock"
                description="Stock de insumos con trazabilidad de lotes y costos."
                icon="square-3-stack-3d"
                :href="route('modulos.operaciones.gestionstock')"
                action="Abrir"
            />
        @endcan

        @can('ver-partes-diarios')
            <x-ui.module-card
                title="Partes Diarios"
                description="Registro y control de partes diarios de trabajo."
                icon="clipboard-document-check"
                :href="route('partes-diarios.index')"
            />
        @endcan

        @can('ver-unidades-medida')
            <x-ui.module-card
                title="Unidades de Medida"
                description="Configuración de unidades de medida del sistema."
                icon="scale"
                :href="route('unidades-medida.index')"
            />
        @endcan
    </div>
</div>
@endsection
