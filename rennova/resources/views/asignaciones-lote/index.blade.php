@extends('layouts.app')

@section('title', 'Asignaciones por Lote')

@section('content')
    <x-ui.page-header
        title="Asignaciones por Lote"
        description="Asignaciones de empleados y maquinarias por lote."
        icon="link"
    />

    @livewire('asignaciones-lote', ['loteId' => request('lote')])
@endsection