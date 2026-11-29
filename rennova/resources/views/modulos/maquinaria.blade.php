@extends('layouts.app')

@section('content')
<div class="page-shell">
    <x-ui.page-header
        title="Gestión de Maquinaria"
        description="Flota, mantenimientos y costos operativos."
        icon="truck"
    />

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @can('ver-maquinarias')
            <x-ui.module-card title="Maquinarias" icon="truck" :href="route('maquinarias.index')" />
        @endcan

        @can('ver-mantenimientos')
            <x-ui.module-card title="Mantenimientos" icon="wrench" :href="route('mantenimientos.index')" />
        @endcan

        @can('ver-kits-mantenimiento')
            <x-ui.module-card title="Kits de Mantenimiento" icon="cog" :href="route('kits-mantenimiento.index')" />
        @endcan

        @can('ver-historico-costos-maquinarias')
            <x-ui.module-card
                title="Costos de Maquinaria"
                icon="chart-bar"
                :href="route('historico-costos-maquinarias.index')"
                action="Ver histórico"
            />
        @endcan

        @can('ver-tipos-maquinaria')
            <x-ui.module-card title="Tipos de Maquinaria" icon="cog-6-tooth" :href="route('tipos-maquinaria.index')" />
        @endcan

        @can('configurar-notificaciones-mantenimiento')
            <x-ui.module-card
                title="Configuración de Notificaciones"
                icon="bell"
                :href="route('configuracion-notificaciones.index')"
                action="Configurar"
            />
        @endcan
    </div>
</div>
@endsection
