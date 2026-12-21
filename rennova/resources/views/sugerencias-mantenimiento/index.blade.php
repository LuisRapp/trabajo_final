@extends('layouts.app')

@section('content')
    @livewire('sugerencias-mantenimiento', ['notificacionId' => $notificacionId])
@endsection
