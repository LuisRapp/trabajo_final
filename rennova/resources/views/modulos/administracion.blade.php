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
            <x-ui.module-card titulo="Usuarios" icono="users" :href="route('usuarios.index')" />
        @endcan

        @can('gestionar-permisos')
            <x-ui.module-card titulo="Roles y Permisos" icono="shield-check" :href="route('roles-permisos.index')" />
        @endcan

        @can('ver-auditoria')
            <x-ui.module-card
                titulo="Auditorías"
                icono="document-text"
                :href="route('auditorias.index')"
                accion="Ver historial"
            />
        @endcan

        @can('configurar-mantenimiento')
            <x-ui.module-card
                titulo="Configuración Mantenimiento"
                icono="calendar-date-range"
                :href="route('configuracion-mantenimiento.index')"
                accion="Configurar"
            />
        @endcan

        @can('ver-categorias-madera')
            <x-ui.module-card titulo="Categorías de Madera" icono="tag" :href="route('categorias-madera.index')" />
        @endcan

        @can('ver-unidades-medida')
            <x-ui.module-card titulo="Unidades de Medida" icono="scale" :href="route('unidades-medida.index')" />
        @endcan

        @can('ver-lista-precios')
            <x-ui.module-card titulo="Lista de Precios" icono="currency-dollar" :href="route('lista-precios.index')" />
        @endcan

        @can('ver-tipos-maquinaria')
            <x-ui.module-card titulo="Tipos de Maquinaria" icono="cog-6-tooth" :href="route('tipos-maquinaria.index')" />
        @endcan

        @can('ver-tipos-mantenimiento')
            <x-ui.module-card titulo="Tipos de Mantenimiento" icono="wrench-screwdriver" :href="route('tipos-mantenimiento.index')" />
        @endcan

        @can('ver-roles-laborales')
            <x-ui.module-card titulo="Roles Laborales" icono="briefcase" :href="route('roles-laborales.index')" />
        @endcan
    </div>
</div>
@endsection
