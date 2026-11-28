@extends('layouts.app')

@section('content')
<div class="page-shell">
    <x-ui.page-header
        title="Estado de procesos"
        description="Monitoreo de los procesos automatizados: qué hace cada uno, cómo se dispara y en qué estado están."
        icon="queue-list"
    />

    @livewire('estado-procesos')
</div>
@endsection
