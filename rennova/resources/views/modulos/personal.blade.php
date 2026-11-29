@extends('layouts.app')

@section('content')
<div class="page-shell">
    <x-ui.page-header
        title="Gestión de Personal"
        description="Empleados, choferes, pagos y asignaciones."
        icon="users"
    />

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @can('ver-empleados')
            <x-ui.module-card title="Empleados" icon="user" :href="route('empleados.index')" />
        @endcan

        @can('ver-choferes')
            <x-ui.module-card title="Choferes" icon="identification" :href="route('choferes.index')" />
        @endcan

        @can('ver-adelantos')
            <x-ui.module-card title="Adelantos" icon="banknotes" :href="route('adelantos.index')" />
        @endcan

        @can('ver-recibos')
            <x-ui.module-card title="Recibos" icon="document-text" :href="route('recibos.index')" />
        @endcan

        @can('ver-liquidacion-pagos')
            <x-ui.module-card title="Liquidación de Pagos" icon="calculator" :href="route('liquidacion-pagos.index')" />
        @endcan

        @can('ver-asignaciones-lote')
            <x-ui.module-card title="Asignaciones por Lote" icon="link" :href="route('asignaciones-lote.index')" />
        @endcan

        @can('ver-roles-laborales')
            <x-ui.module-card title="Roles Laborales" icon="shield-check" :href="route('roles-laborales.index')" />
        @endcan

        @can('ver-roles-laborales')
            <x-ui.module-card
                title="Histórico Roles"
                icon="clock"
                :href="route('historico-roles-laborales.index')"
                action="Ver histórico"
            />
        @endcan
    </div>
</div>
@endsection
