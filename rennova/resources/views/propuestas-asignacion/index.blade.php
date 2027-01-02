@extends('layouts.app')

@section('title', 'Propuestas Automáticas')

@section('content')
    @livewire('allocation-proposals', ['loteId' => request('lote')])
@endsection
