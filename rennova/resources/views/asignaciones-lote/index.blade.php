@extends('layouts.app')

@section('title', 'Asignaciones por Lote')

@section('content')
    <x-ui.page-header
        title="Asignaciones por Lote"
        description="Asignación manual de empleados y maquinarias por lote."
        icon="link"
    >
        <x-slot:actions>
            @can('ver-propuestas-asignacion')
                <a href="{{ route('propuestas-asignacion.index') }}" class="btn-secondary">
                    <flux:icon.sparkles class="size-4" />
                    Propuestas de asignación
                </a>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @livewire('asignaciones-lote', ['loteId' => request('lote')])
@endsection