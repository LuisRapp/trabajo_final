@props(['valor' => null, 'rendimiento' => null])

@php
    $historial = (float) ($valor ?? 0);
    $tn = ($rendimiento !== null && (float) $rendimiento > 0) ? (float) $rendimiento : null;
    $texto = 'sin historial';

    if ($tn !== null) {
        $texto = 'tn/día: '.number_format($tn, 1, ',', '.');
    } elseif ($historial > 0) {
        $numero = rtrim(rtrim(number_format($historial, 2, ',', ''), '0'), ',');
        $texto = 'historial: '.$numero.' d';
    }
@endphp

<x-ui.badge variant="neutral">{{ $texto }}</x-ui.badge>
