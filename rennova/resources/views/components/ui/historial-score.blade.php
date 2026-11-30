@props(['valor' => null, 'rendimiento' => null])

@php
    $historial = (float) ($valor ?? 0);
    $kg = ($rendimiento !== null && (float) $rendimiento > 0) ? (float) $rendimiento : null;
    $texto = 'sin historial';

    if ($kg !== null) {
        $texto = 'kg/día: '.number_format($kg, 0, ',', '.');
    } elseif ($historial > 0) {
        $numero = rtrim(rtrim(number_format($historial, 2, ',', ''), '0'), ',');
        $texto = 'historial: '.$numero.' d';
    }
@endphp

<x-ui.badge variant="neutral">{{ $texto }}</x-ui.badge>
