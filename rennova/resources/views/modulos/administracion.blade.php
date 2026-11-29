@extends('layouts.app')

@section('content')
<div class="page-shell">
    <x-ui.page-header
        title="Administración"
        description="Usuarios, roles, permisos y configuración del sistema."
        icon="shield-exclamation"
    />

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @can('gestionar-usuarios')
            <x-ui.module-card title="Usuarios" icon="users" :href="route('usuarios.index')" />
        @endcan

        @can('gestionar-permisos')
            <x-ui.module-card title="Roles y Permisos" icon="shield-check" :href="route('roles-permisos.index')" />
        @endcan

        @can('ver-auditoria')
            <x-ui.module-card
                title="Auditorías"
                icon="document-text"
                :href="route('auditorias.index')"
                action="Ver historial"
            />
        @endcan

        @can('configurar-mantenimiento')
            <x-ui.module-card
                title="Configuración Mantenimiento"
                icon="calendar-date-range"
                :href="route('configuracion-mantenimiento.index')"
                action="Configurar"
            />
        @endcan

        @can('ver-categorias-madera')
            <x-ui.module-card title="Categorías de Madera" icon="tag" :href="route('categorias-madera.index')" />
        @endcan

        @can('ver-unidades-medida')
            <x-ui.module-card title="Unidades de Medida" icon="scale" :href="route('unidades-medida.index')" />
        @endcan

        @can('ver-lista-precios')
            <x-ui.module-card title="Lista de Precios" icon="currency-dollar" :href="route('lista-precios.index')" />
        @endcan

        @can('ver-tipos-maquinaria')
            <x-ui.module-card title="Tipos de Maquinaria" icon="cog-6-tooth" :href="route('tipos-maquinaria.index')" />
        @endcan

        @can('ver-tipos-mantenimiento')
            <x-ui.module-card title="Tipos de Mantenimiento" icon="wrench-screwdriver" :href="route('tipos-mantenimiento.index')" />
        @endcan

        @can('ver-roles-laborales')
            <x-ui.module-card title="Roles Laborales" icon="briefcase" :href="route('roles-laborales.index')" />
        @endcan
    </div>
</div>
@endsection
