@extends('layouts.app')

@section('content')
<div class="page-shell">
    <x-ui.page-header title="Mis Notificaciones" icon="bell" description="Avisos del sistema para tu usuario." />

    @livewire('notificaciones-sistema')
</div>
@endsection
