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
            <x-ui.module-card titulo="Maquinarias" icono="truck" :href="route('maquinarias.index')" />
        @endcan

        @can('ver-mantenimientos')
            <x-ui.module-card titulo="Mantenimientos" icono="wrench" :href="route('mantenimientos.index')" />
        @endcan

        @can('ver-kits-mantenimiento')
            <x-ui.module-card titulo="Kits de Mantenimiento" icono="cog" :href="route('kits-mantenimiento.index')" />
        @endcan

        @can('ver-historico-costos-maquinarias')
            <x-ui.module-card
                titulo="Costos de Maquinaria"
                icono="chart-bar"
                :href="route('historico-costos-maquinarias.index')"
                accion="Ver histórico"
            />
        @endcan

        @can('ver-tipos-maquinaria')
            <x-ui.module-card titulo="Tipos de Maquinaria" icono="cog-6-tooth" :href="route('tipos-maquinaria.index')" />
        @endcan

        @can('configurar-notificaciones-mantenimiento')
            <x-ui.module-card
                titulo="Configuración de Notificaciones"
                icono="bell"
                :href="route('configuracion-notificaciones.index')"
                accion="Configurar"
            />
        @endcan
    </div>
</div>
@endsection
