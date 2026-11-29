@extends('layouts.app')

@section('content')
<div class="page-shell">
    <x-ui.page-header
        title="Inventario Forestal"
        description="Lotes, clientes, ventas y productos forestales."
        icon="map-pin"
    />

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @can('ver-lotes')
            <x-ui.module-card title="Lotes" icon="map-pin" :href="route('lotes.index')" />
        @endcan

        @can('ver-clientes')
            <x-ui.module-card title="Clientes" icon="users" :href="route('clientes.index')" />
        @endcan

        @can('ver-ventas')
            <x-ui.module-card title="Ventas" icon="document-text" :href="route('ventas.index')" />
        @endcan

        @can('ver-cargas')
            <x-ui.module-card title="Cargas" icon="cube" :href="route('cargas.index')" />
        @endcan

        @can('ver-categorias-madera')
            <x-ui.module-card title="Categorías de Madera" icon="tag" :href="route('categorias-madera.index')" />
        @endcan

        @can('ver-lista-precios')
            <x-ui.module-card title="Lista de Precios" icon="currency-dollar" :href="route('lista-precios.index')" />
        @endcan
    </div>
</div>
@endsection
